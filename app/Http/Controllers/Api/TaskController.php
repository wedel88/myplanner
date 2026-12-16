<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskController extends Controller
{
    // Hilfsmethode: Prüft, ob der User Zugriff auf das Projekt der Task hat
    private function hasProjectAccess($projectId)
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return Project::where('id', $projectId)
            ->where(function ($query) use ($user) {
                // 1. Ist der User der Ersteller des Projekts?
                $query->where('user_id', $user->id)
                    // 2. Ist der User direkt im Projekt?
                    ->orWhereHas('users', function ($q) use ($user) {
                        $q->where('users.id', $user->id);
                    })
                    // 3. NEU: Ist der User Mitglied der Gruppe, zu der das Projekt gehört?
                    ->orWhereHas('group', function ($q) use ($user) {
                        $q->whereHas('users', function ($subQuery) use ($user) {
                            $subQuery->where('users.id', $user->id);
                        });
                    });
            })->exists();
    }

    // Hilfsmethode: Holt die Projekt-ID über die Container-ID
    private function getProjectIdFromContainer($containerId)
    {
        $container = Container::find($containerId);

        return $container ? $container->project_id : null;
    }

    // Alle Aufgaben abrufen
    public function index(Request $request)
    {
        // 1. Abgelaufene Tasks prüfen (unverändert)
        Task::whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->whereNotIn('status', ['completed', 'closed_incomplete'])
            ->update(['status' => 'closed_incomplete']);

        // 2. Tasks laden
        $query = Task::query();
        if ($request->has('container_id')) {
            $query->where('container_id', $request->container_id);
        }

        return response()->json($query->with('subtasks', 'comments')->get(), 200);
    }

    // Eine neue Aufgabe erstellen
    public function store(Request $request)
    {
        $validated = $request->validate([
            'container_id' => 'required|exists:containers,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:open,in_progress,completed,closed_incomplete',
            'is_ready' => 'sometimes|boolean',
            'planned_start_at' => 'nullable|date',
            'planned_end_at' => 'nullable|date',
            'due_at' => 'nullable|date',
            'assigned_user_id' => 'nullable|exists:users,id', // NEU: Zuweisung erlauben
        ]);

        // SICHERHEIT: Darf der User in dieses Projekt schreiben?
        $projectId = $this->getProjectIdFromContainer($validated['container_id']);
        if (! $projectId || ! $this->hasProjectAccess($projectId)) {
            return response()->json(['message' => 'Kein Zugriff auf dieses Projekt.'], 403);
        }

        // Force-Status der Spalte anwenden
        $container = Container::find($validated['container_id']);
        if ($container && $container->force_status) {
            $validated['status'] = $container->force_status;
        } elseif (! isset($validated['status'])) {
            $validated['status'] = 'open';
        }

        if (! isset($validated['is_ready'])) {
            $validated['is_ready'] = false;
        }
        if (! isset($validated['due_at'])) {
            $projectId = $container->project_id;
            $project = Project::find($projectId);
            if ($project && $project->due_at) {
                $validated['due_at'] = $project->due_at;
            }
        }

        $task = Task::create($validated);

        return response()->json([
            'message' => 'Aufgabe erfolgreich erstellt!',
            'data' => $task->load('subtasks'),
        ], 201);
    }

    // Eine einzelne Aufgabe anzeigen
    public function show(Task $task)
    {
        // SICHERHEIT: Prüfen, ob User Zugriff auf das Projekt hat
        $projectId = $task->container->project_id;
        if (! $this->hasProjectAccess($projectId)) {
            return response()->json(['message' => 'Kein Zugriff auf diese Aufgabe.'], 403);
        }

        return response()->json($task->load('subtasks', 'comments', 'attachments'), 200);
    }

    // Eine Aufgabe aktualisieren (z.B. Häkchen setzen)
    public function update(Request $request, Task $task)
    {
        // 1. Grundsätzlicher Zugriff auf das Projekt prüfen
        $projectId = $task->container->project_id;
        if (! $this->hasProjectAccess($projectId)) {
            return response()->json(['message' => 'Kein Zugriff auf diese Aufgabe.'], 403);
        }

        $user = Auth::user();
        $project = Project::find($projectId);

        // 2. Rollen-Prüfung für die Zuweisung
        if ($request->has('assigned_user_id') && $request->input('assigned_user_id') != $task->assigned_user_id) {

            // Prüfen, ob der User Admin/PO ist oder das Projekt erstellt hat
            $isOwner = ($project->user_id === $user->id);
            $isAdminOrPO = false;
            if ($project->group_id) {
                $role = $project->group->users()->where('user_id', $user->id)->first()?->pivot->role;
                if (in_array($role, ['admin', 'product_owner'])) {
                    $isAdminOrPO = true;
                }
            }

            // NEU: Hier ist die Regel für das "Ziehen" von Aufgaben
            $assigningToSelf = ((int) $request->input('assigned_user_id') === $user->id);
            $taskAlreadyAssigned = ($task->assigned_user_id !== null);

            // Wenn der User ein normales Mitglied ist:
            if (! $isOwner && ! $isAdminOrPO) {
                // Er darf sich nur selbst zuweisen, WENN die Aufgabe noch niemandem gehört.
                if ($assigningToSelf && $taskAlreadyAssigned) {
                    return response()->json([
                        'message' => 'Diese Aufgabe ist bereits jemand anderem zugewiesen. Du kannst sie nicht übernehmen.',
                    ], 403);
                }

                // Er darf niemanden anderen zuweisen
                if (! $assigningToSelf) {
                    return response()->json([
                        'message' => 'Keine Berechtigung: Nur Admins und Product Owner dürfen Aufgaben zuweisen.',
                    ], 403);
                }
            }
        }

        // 3. Validierung (wie gehabt)
        $validated = $request->validate([
            'container_id' => 'sometimes|exists:containers,id',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'sometimes|in:open,in_progress,completed,closed_incomplete',
            'is_ready' => 'sometimes|boolean',
            'planned_start_at' => 'nullable|date',
            'planned_end_at' => 'nullable|date',
            'due_at' => 'nullable|date',
            'assigned_user_id' => 'nullable|exists:users,id',
            'recurrence' => 'sometimes|string|in:none,daily,weekly,monthly',
            'recurrence_day_of_week' => 'nullable|integer|between:1,7',
            'recurrence_day_of_month' => 'nullable|integer|between:1,31',
        ]);

        $task->update($validated);

        return response()->json([
            'message' => 'Aufgabe aktualisiert',
            'data' => $task->load('subtasks'),
        ], 200);
    }

    // Eine Aufgabe löschen
    public function destroy(Task $task)
    {
        // SICHERHEIT: Prüfen, ob User Zugriff auf das Projekt hat
        $projectId = $task->container->project_id;
        if (! $this->hasProjectAccess($projectId)) {
            return response()->json(['message' => 'Kein Zugriff auf diese Aufgabe.'], 403);
        }

        $task->delete();

        return response()->json(['message' => 'Aufgabe gelöscht'], 200);
    }

    // Task verschieben (mit Force-Status und Reset des Häkchens)
    public function move(Request $request, Task $task)
    {
        // SICHERHEIT: Prüfen, ob User Zugriff auf das Projekt hat
        $projectId = $task->container->project_id;
        if (! $this->hasProjectAccess($projectId)) {
            return response()->json(['message' => 'Kein Zugriff auf diese Aufgabe.'], 403);
        }

        $request->validate([
            'container_id' => 'required|exists:containers,id',
            'position' => 'nullable|integer',
        ]);

        $targetContainerId = $request->container_id;
        $newPosition = $request->position ?? 0;

        $targetContainer = Container::find($targetContainerId);
        $newStatus = $task->status;

        if ($targetContainer && $targetContainer->force_status) {
            $newStatus = $targetContainer->force_status;
        }

        $task->update([
            'container_id' => $targetContainerId,
            'position' => $newPosition,
            'status' => $newStatus,
            'is_ready' => false, // WICHTIG: Häkchen zurücksetzen
        ]);

        // NEU: is_ready in die Antwort packen, damit das Frontend es sofort weiß
        return response()->json([
            'message' => 'Task verschoben',
            'new_status' => $newStatus,
            'is_ready' => false,
        ]);
    }
}
