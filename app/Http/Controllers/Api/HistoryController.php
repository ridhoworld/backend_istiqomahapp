<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Services\ChecklistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function __construct(private readonly ChecklistService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $user = $request->user();
        $tz = $this->service->userTimezone($user);
        $date = $this->service->parseUserDate($user, $validated['date'] ?? null);

        $tasks = $this->service->tasksForDate($user, $date, onlyActive: false);

        $completions = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', $date->toDateString())
            ->get()
            ->keyBy('task_id');

        $items = $tasks->map(function (Task $task) use ($completions, $tz) {
            $completion = $completions->get($task->id);

            return [
                'task_id' => $task->id,
                'title' => $completion ? $completion->task_title : $task->title,
                'description' => $task->description,
                'completed' => $completion !== null,
                'completed_at' => $completion?->completed_at?->copy()->setTimezone($tz)->toIso8601String(),
                'is_deleted' => $task->deleted_at !== null,
            ];
        })->values();

        $completedCount = $items->where('completed', true)->count();

        return response()->json([
            'date' => $date->toDateString(),
            'account_created_date' => $user->created_at->copy()->setTimezone($tz)->toDateString(),
            'editable' => $this->service->isDateEditable($user, $date),
            'completed_count' => $completedCount,
            'total_count' => $items->count(),
            'items' => $items,
        ]);
    }
}

