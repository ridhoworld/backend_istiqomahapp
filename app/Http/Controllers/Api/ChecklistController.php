<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Services\ChecklistService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChecklistController extends Controller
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
        $date = $this->service->parseUserDate($user, $validated['date'] ?? null);
        $today = $this->service->userToday($user);

        $tasks = $this->service->tasksForDate($user, $date, onlyActive: true);

        $completions = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', $date->toDateString())
            ->get()
            ->keyBy('task_id');

        $tz = $this->service->userTimezone($user);

        $items = $tasks->map(function (Task $task) use ($completions, $tz) {
            $completion = $completions->get($task->id);

            return [
                'task_id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'sort_order' => $task->sort_order,
                'completed' => $completion !== null,
                'completed_at' => $completion?->completed_at?->copy()->setTimezone($tz)->toIso8601String(),
            ];
        })->values();

        $completedCount = $items->where('completed', true)->count();

        return response()->json([
            'date' => $date->toDateString(),
            'today' => $today->toDateString(),
            'editable' => $this->service->isDateEditable($user, $date),
            'completed_count' => $completedCount,
            'total_count' => $items->count(),
            'items' => $items,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'task_id' => ['required', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $user = $request->user();
        $date = $this->service->parseUserDate($user, $validated['date'] ?? null);

        if (!$this->service->isDateEditable($user, $date)) {
            return response()->json([
                'message' => 'Checklist hanya dapat diubah untuk hari ini hingga 7 hari ke belakang.',
            ], 422);
        }

        $task = Task::query()
            ->where('id', $validated['task_id'])
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();

        if (!$task) {
            return response()->json([
                'message' => 'Task tidak ditemukan atau sedang nonaktif.',
            ], 404);
        }

        $tz = $this->service->userTimezone($user);
        $taskCreatedDate = $task->created_at->copy()->setTimezone($tz)->startOfDay();
        if ($taskCreatedDate->gt($date)) {
            return response()->json([
                'message' => 'Task belum dibuat pada tanggal tersebut.',
            ], 422);
        }

        $completion = TaskCompletion::updateOrCreate(
            [
                'task_id' => $task->id,
                'completed_date' => $date->toDateString(),
            ],
            [
                'user_id' => $user->id,
                'task_title' => $task->title,
                'completed_at' => Carbon::now('UTC'),
            ]
        );

        return response()->json([
            'message' => 'Task ditandai selesai.',
            'completion' => [
                'id' => $completion->id,
                'task_id' => $completion->task_id,
                'completed_date' => $date->toDateString(),
                'completed_at' => $completion->completed_at->copy()->setTimezone($tz)->toIso8601String(),
            ],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'task_id' => ['required', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $user = $request->user();
        $date = $this->service->parseUserDate($user, $validated['date'] ?? null);

        if (!$this->service->isDateEditable($user, $date)) {
            return response()->json([
                'message' => 'Checklist hanya dapat diubah untuk hari ini hingga 7 hari ke belakang.',
            ], 422);
        }

        TaskCompletion::query()
            ->where('user_id', $user->id)
            ->where('task_id', $validated['task_id'])
            ->whereDate('completed_date', $date->toDateString())
            ->delete();

        return response()->json([
            'message' => 'Centang task dibatalkan.',
        ]);
    }
}

