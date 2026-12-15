<?php

namespace App\Http\Controllers\Api;

use App\Exports\ChecklistListExport;
use App\Exports\ChecklistMatrixExport;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Services\ChecklistService;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function __construct(private readonly ChecklistService $service)
    {
    }

    public function export(Request $request): BinaryFileResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
            'type' => ['nullable', Rule::in(['list', 'matrix'])],
        ]);

        $user = $request->user();
        $tz = $this->service->userTimezone($user);
        $from = $this->service->parseUserDate($user, $validated['from']);
        $to = $this->service->parseUserDate($user, $validated['to']);

        if ($from->gt($to)) {
            return response()->json([
                'message' => 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.',
            ], 422);
        }

        $format = $validated['format'] ?? 'xlsx';
        $type = $validated['type'] ?? 'list';
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;

        $completions = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', '>=', $from->toDateString())
            ->whereDate('completed_date', '<=', $to->toDateString())
            ->get();

        $completionLookup = [];
        foreach ($completions as $c) {
            $completionLookup[$c->task_id][$c->completed_date->format('Y-m-d')] = $c;
        }

        $endOfRangeUtc = $to->copy()->endOfDay()->setTimezone('UTC');
        $tasks = Task::query()
            ->withTrashed()
            ->where('user_id', $user->id)
            ->where('created_at', '<=', $endOfRangeUtc)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $period = CarbonPeriod::create($from, $to);
        $dates = [];
        foreach ($period as $day) {
            $dates[] = $day->toDateString();
        }

        $filename = sprintf('istiqomah-%s-%s-%s.%s', $type, $from->toDateString(), $to->toDateString(), $format);

        if ($type === 'matrix') {
            $rows = collect();
            foreach ($tasks as $task) {
                if ($task->deleted_at !== null && empty($completionLookup[$task->id])) {
                    continue;
                }
                if (!$task->is_active && empty($completionLookup[$task->id])) {
                    continue;
                }

                $row = [$task->title];
                $doneCount = 0;
                $possibleCount = 0;
                $taskStart = $task->created_at->copy()->setTimezone($tz)->toDateString();

                foreach ($dates as $dateStr) {
                    if ($dateStr < $taskStart) {
                        $row[] = '';
                        continue;
                    }
                    $possibleCount++;
                    if (isset($completionLookup[$task->id][$dateStr])) {
                        $row[] = 'Selesai';
                        $doneCount++;
                    } else {
                        $row[] = 'Tidak';
                    }
                }

                $consistency = $possibleCount > 0 ? round(($doneCount / $possibleCount) * 100, 1) : 0;
                $row[] = $doneCount;
                $row[] = $consistency . '%';
                $rows->push($row);
            }

            return Excel::download(new ChecklistMatrixExport($rows, $dates), $filename, $writerType);
        }

        // List format
        $rows = collect();
        foreach ($dates as $dateStr) {
            foreach ($tasks as $task) {
                $taskStart = $task->created_at->copy()->setTimezone($tz)->toDateString();
                if ($dateStr < $taskStart) {
                    continue;
                }

                $completion = $completionLookup[$task->id][$dateStr] ?? null;

                if ($task->deleted_at !== null && $completion === null) {
                    continue;
                }
                if (!$task->is_active && $completion === null) {
                    continue;
                }

                $rows->push([
                    $dateStr,
                    $completion ? $completion->task_title : $task->title,
                    $completion ? 'Selesai' : 'Tidak',
                    $completion ? $completion->completed_at->copy()->setTimezone($tz)->format('Y-m-d H:i:s') : '-',
                ]);
            }
        }

        return Excel::download(new ChecklistListExport($rows), $filename, $writerType);
    }
}

