<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Services\ChecklistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecapController extends Controller
{
    public function __construct(private readonly ChecklistService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = $this->service->userToday($user);

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $from = isset($validated['from'])
            ? $this->service->parseUserDate($user, $validated['from'])
            : $today->copy()->startOfWeek();

        $to = isset($validated['to'])
            ? $this->service->parseUserDate($user, $validated['to'])
            : $today->copy();

        if ($from->gt($to)) {
            return response()->json([
                'message' => 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.',
            ], 422);
        }

        $totalDaysInRange = (int) $from->diffInDays($to) + 1;
        $tz = $this->service->userTimezone($user);
        $endOfRangeUtc = $to->copy()->endOfDay()->setTimezone('UTC');

        $tasks = Task::query()
            ->withTrashed()
            ->where('user_id', $user->id)
            ->where('created_at', '<=', $endOfRangeUtc)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allCompletions = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', '<=', $to->toDateString())
            ->orderBy('completed_date')
            ->get()
            ->groupBy('task_id');

        $taskRecaps = [];
        $totalCompletions = 0;
        $totalPossible = 0;

        foreach ($tasks as $task) {
            $taskCompletions = $allCompletions->get($task->id, collect());
            $allDates = $taskCompletions
                ->map(fn (TaskCompletion $c) => $c->completed_date->format('Y-m-d'))
                ->unique()
                ->values()
                ->all();

            $rangeDates = array_values(array_filter(
                $allDates,
                fn (string $d) => $d >= $from->toDateString() && $d <= $to->toDateString()
            ));

            // Skip soft-deleted tasks that have zero completions in the selected range
            if ($task->deleted_at !== null && count($rangeDates) === 0) {
                continue;
            }

            $taskStart = $task->created_at->copy()->setTimezone($tz)->startOfDay();
            $effectiveFrom = $taskStart->gt($from) ? $taskStart : $from;
            $effectiveTotalDays = $effectiveFrom->lte($to)
                ? (int) $effectiveFrom->diffInDays($to) + 1
                : 0;

            $completedDays = count($rangeDates);
            $consistency = $effectiveTotalDays > 0
                ? round(($completedDays / $effectiveTotalDays) * 100, 1)
                : 0.0;

            $streaks = $this->service->calculateStreaks($allDates, $from, $to, $today);

            $totalCompletions += $completedDays;
            $totalPossible += $effectiveTotalDays;

            $taskRecaps[] = [
                'task_id' => $task->id,
                'title' => $task->title,
                'is_active' => $task->is_active,
                'is_deleted' => $task->deleted_at !== null,
                'completed_days' => $completedDays,
                'total_days' => $effectiveTotalDays,
                'total_days_in_range' => $totalDaysInRange,
                'consistency_percentage' => $consistency,
                'current_streak' => $streaks['current_streak'],
                'longest_streak' => $streaks['longest_streak'],
                'completed_dates' => $rangeDates,
            ];
        }

        $overallConsistency = $totalPossible > 0
            ? round(($totalCompletions / $totalPossible) * 100, 1)
            : 0.0;

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total_days' => $totalDaysInRange,
            'summary' => [
                'total_completions' => $totalCompletions,
                'total_possible' => $totalPossible,
                'overall_consistency' => $overallConsistency,
            ],
            'tasks' => $taskRecaps,
        ]);
    }
}

