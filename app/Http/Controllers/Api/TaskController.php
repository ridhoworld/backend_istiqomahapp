<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tasks = Task::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'tasks' => $tasks,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $maxOrder = Task::query()
            ->where('user_id', $request->user()->id)
            ->max('sort_order') ?? 0;

        $task = Task::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'is_active' => true,
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'message' => 'Task berhasil ditambahkan.',
            'task' => $task,
        ], 201);
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTask($request, $task);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $task->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Task berhasil diperbarui.',
            'task' => $task->fresh(),
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTask($request, $task);

        $task->delete();

        return response()->json([
            'message' => 'Task berhasil dihapus.',
        ]);
    }

    public function toggleActive(Request $request, Task $task): JsonResponse
    {
        $this->authorizeTask($request, $task);

        $task->update([
            'is_active' => !$task->is_active,
        ]);

        return response()->json([
            'message' => $task->is_active ? 'Task diaktifkan.' : 'Task dinonaktifkan.',
            'task' => $task->fresh(),
        ]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'integer'],
        ]);

        $userId = $request->user()->id;

        DB::transaction(function () use ($validated, $userId) {
            foreach ($validated['order'] as $index => $taskId) {
                Task::query()
                    ->where('id', $taskId)
                    ->where('user_id', $userId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        $tasks = Task::query()
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'message' => 'Urutan task berhasil diperbarui.',
            'tasks' => $tasks,
        ]);
    }

    private function authorizeTask(Request $request, Task $task): void
    {
        if ($task->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak memiliki akses ke task ini.');
        }
    }
}

