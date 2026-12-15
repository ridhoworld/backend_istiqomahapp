<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Services\ChecklistService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ExportController extends Controller
{
    public function __construct(private readonly ChecklistService $service)
    {
    }

    public function export(Request $request): Response|JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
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

        $type = $validated['type'] ?? 'list';

        $lookup = [];
        TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', '>=', $from->toDateString())
            ->whereDate('completed_date', '<=', $to->toDateString())
            ->get()
            ->each(function (TaskCompletion $c) use (&$lookup) {
                $lookup[$c->task_id][$c->completed_date->format('Y-m-d')] = $c;
            });

        $tasks = Task::query()
            ->withTrashed()
            ->where('user_id', $user->id)
            ->where('created_at', '<=', $to->copy()->endOfDay()->setTimezone('UTC'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $dates = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $dates[] = $day->toDateString();
        }

        $rows = [];
        foreach ($tasks as $task) {
            $hasCompletions = !empty($lookup[$task->id]);
            if (($task->deleted_at !== null || !$task->is_active) && !$hasCompletions) {
                continue;
            }
            $taskStart = $task->created_at->copy()->setTimezone($tz)->toDateString();

            if ($type === 'matrix') {
                $cells = [];
                $done = 0;
                $possible = 0;
                foreach ($dates as $d) {
                    if ($d < $taskStart) {
                        $cells[] = '';
                        continue;
                    }
                    $possible++;
                    if (isset($lookup[$task->id][$d])) {
                        $cells[] = 'Y';
                        $done++;
                    } else {
                        $cells[] = 'N';
                    }
                }
                $rows[] = [
                    'title' => $task->title,
                    'cells' => $cells,
                    'done' => $done,
                    'percent' => $possible > 0 ? round($done / $possible * 100, 1) : 0,
                ];
            } else {
                foreach ($dates as $d) {
                    if ($d < $taskStart) {
                        continue;
                    }
                    $c = $lookup[$task->id][$d] ?? null;
                    $rows[] = [
                        'date' => $d,
                        'title' => $c ? $c->task_title : $task->title,
                        'done' => $c !== null,
                        'time' => $c ? $c->completed_at->copy()->setTimezone($tz)->format('H:i') : '-',
                    ];
                }
            }
        }

        if ($type === 'list') {
            usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']));
        }

        $pdf = Pdf::loadView('exports.report', [
            'user' => $user,
            'type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'dates' => $dates,
            'rows' => $rows,
            'generatedAt' => Carbon::now($tz)->format('d/m/Y H:i'),
        ])->setPaper('a4', $type === 'matrix' ? 'landscape' : 'portrait');

        return $pdf->download(sprintf('istiqomah-%s-%s-%s.pdf', $type, $from->toDateString(), $to->toDateString()));
    }
}
