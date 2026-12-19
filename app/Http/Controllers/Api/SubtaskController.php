<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subtask;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubtaskController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Subtask::class);

        $validated = $request->validate([
            'task_id' => 'sometimes|required|integer|exists:tasks,id',
        ]);

        $query = Subtask::accessibleBy($request->user());

        if (isset($validated['task_id'])) {
            $task = Task::findOrFail($validated['task_id']);

            Gate::authorize('view', $task);

            $query->where('task_id', $task->id);
        }

        return response()->json(
            $query->orderBy('position')
                ->orderBy('id')
                ->get(),
            200
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'task_id' => 'required|integer|exists:tasks,id',
            'title' => 'required|string|max:255',
            'is_completed' => 'nullable|boolean',
        ]);

        $task = Task::findOrFail($validated['task_id']);

        Gate::authorize('create', [Subtask::class, $task]);

        $validated['is_completed'] = $validated['is_completed'] ?? false;

        $subtask = $task->subtasks()->create($validated);

        return response()->json([
            'message' => 'Subtask erfolgreich erstellt!',
            'data' => $subtask,
        ], 201);
    }

    public function show(Subtask $subtask)
    {
        Gate::authorize('view', $subtask);

        return response()->json($subtask, 200);
    }

    public function update(Request $request, Subtask $subtask)
    {
        Gate::authorize('update', $subtask);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'is_completed' => 'sometimes|boolean',
        ]);

        $subtask->update($validated);

        return response()->json([
            'message' => 'Subtask aktualisiert',
            'data' => $subtask,
        ], 200);
    }

    public function destroy(Subtask $subtask)
    {
        Gate::authorize('delete', $subtask);

        $subtask->delete();

        return response()->json([
            'message' => 'Subtask gelöscht',
        ], 200);
    }
}
