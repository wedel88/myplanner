<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\Request;
use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;

class ProjectController extends Controller
{
    // Alle Projekte abrufen
    public function index()
    {
        $user = auth()->user();
        $projects = Project::where(function ($query) use ($user) {
            $query->where('user_id', $user->id)
                ->orWhereHas('group', function ($q) use ($user) {
                    $q->whereHas('users', function ($subQuery) use ($user) {
                        $subQuery->where('users.id', $user->id);
                    });
                });
        })
            ->where('is_archived', false) // <-- NEU
            ->with('group')
            ->get();

        return response()->json($projects, 200);
    }

    // Ein einzelnes Projekt mit Containern und Aufgaben anzeigen
    public function show(Project $project)
    {
        // Lädt das Projekt inklusive Gruppe, Anhängen und Tasks
        $project->load([
            'group',
            'attachments.user',
            'containers.tasks.attachments.user'
        ]);

        return response()->json($project, 200);
    }

    // Ein Projekt löschen
    public function destroy(Project $project)
    {
        $project->delete();
        return response()->json(['message' => 'Projekt gelöscht'], 200);
    }
    public function getContainersWithTasks(Project $project)
    {
        // Wir laden Container und Tasks
        $containers = $project->containers()
            ->orderBy('position')
            ->with([
                'tasks' => function ($query) {
                    $query->orderBy('position');
                },
                'tasks.subtasks',
                'tasks.attachments.user'
            ])
            ->get();

        // DER TRICK: Wir zwingen Laravel, die Felder is_ready und force_status 
        // in das JSON zu packen, egal was passiert.
        $containers->each(function ($container) {
            $container->makeVisible(['force_status']);
            $container->tasks->each(function ($task) {
                $task->makeVisible(['is_ready']);
            });
        });

        return response()->json($containers, 200);
    }

    // Ein bestehendes Projekt aktualisieren (Bearbeiten)
    public function update(Request $request, Project $project)
    {
        $user = auth()->user();

        // 1. Grundsätzliche Zugriffsprüfung: Ist der User Besitzer oder Mitglied?
        $hasAccess = $project->user_id === $user->id ||
            $project->users()->where('users.id', $user->id)->exists();

        if (!$hasAccess) {
            return response()->json(['message' => 'Kein Zugriff auf dieses Projekt.'], 403);
        }

        // 2. Wenn die group_id geändert werden soll, prüfen wir die Rollen in der ALTEN und NEUEN Gruppe
        if ($request->has('group_id') && $request->input('group_id') != $project->group_id) {

            // Prüfen: Darf der User in der NEUEN Gruppe Projekte hinzufügen?
            if ($request->input('group_id') !== null) {
                $newGroup = \App\Models\Group::find($request->input('group_id'));
                if ($newGroup) {
                    $pivot = $newGroup->users()->where('user_id', $user->id)->first();
                    $roleInNewGroup = $pivot ? $pivot->pivot->role : null;
                    if (!in_array($roleInNewGroup, ['admin', 'product_owner'])) {
                        return response()->json(['message' => 'Du hast keine Berechtigung, Projekte in diese Gruppe aufzunehmen.'], 403);
                    }
                }
            }

            // Prüfen: Darf der User das Projekt aus der ALTEN Gruppe entfernen?
            if ($project->group_id !== null) {
                $oldGroup = $project->group;
                if ($oldGroup) {
                    $pivot = $oldGroup->users()->where('user_id', $user->id)->first();
                    $roleInOldGroup = $pivot ? $pivot->pivot->role : null;
                    if (!in_array($roleInOldGroup, ['admin', 'product_owner'])) {
                        return response()->json(['message' => 'Du hast keine Berechtigung, dieses Projekt aus der aktuellen Gruppe zu entfernen.'], 403);
                    }
                }
            }
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'sometimes|integer',
            'group_id' => 'nullable|exists:groups,id',
            'is_template' => 'sometimes|boolean', // <-- NEU
            'due_at' => 'nullable|date',          // <-- NEU
        ]);

        // Prüfen, ob sich die Deadline geändert hat
        $newDueDate = $validated['due_at'] ?? null;
        $oldDueDate = $project->due_at;

        $project->update($validated);

        // NEU: Wenn die Deadline geändert wurde, aktualisiere alle OFFENEN Tasks dieses Projekts
        if ($newDueDate !== $oldDueDate) {
            // Wir holen uns alle Tasks, die zu den Containern dieses Projekts gehören
            $taskIds = \App\Models\Task::whereHas('container', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
                // Nur Aufgaben, die noch nicht erledigt oder abgebrochen sind
                ->whereNotIn('status', ['completed', 'closed_incomplete'])
                ->pluck('id');

            // Update alle diese Tasks auf die neue Deadline
            \App\Models\Task::whereIn('id', $taskIds)->update(['due_at' => $newDueDate]);
        }

        return response()->json([
            'message' => 'Projekt erfolgreich aktualisiert!',
            'data' => $project->load('group')
        ], 200);
    }

    // Projekte neu sortieren (für die manuelle Priorisierung per Drag & Drop)
    public function reorder(Request $request)
    {
        $request->validate([
            'project_ids' => 'required|array',
            'project_ids.*' => 'exists:projects,id'
        ]);

        foreach ($request->project_ids as $index => $projectId) {
            Project::where('id', $projectId)->update(['sort_order' => $index]);
        }

        return response()->json([
            'message' => 'Reihenfolge erfolgreich aktualisiert!'
        ], 200);
    }
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'group_id' => 'nullable|exists:groups,id',
            'is_template' => 'sometimes|boolean', // <-- NEU
            'due_at' => 'nullable|date',          // <-- NEU
        ]);

        // Projekt für den aktuellen User erstellen (inklusive group_id falls mitgeschickt)
        $project = auth()->user()->projects()->create($validated);

        // Den Ersteller automatisch als Mitglied hinzufügen
        $project->users()->attach(auth()->id());

        return response()->json($project->load('group'), 201); // 👈 Optional: direkt mit Gruppe zurückgeben
    }
    public function addMember(Request $request, Project $project)
    {
        // 1. Prüfen, ob der aktuelle User überhaupt Zugriff auf das Projekt hat
        $currentUser = auth()->user();
        $hasAccess = $project->user_id === $currentUser->id ||
            $project->users()->where('users.id', $currentUser->id)->exists();

        if (!$hasAccess) {
            return response()->json(['error' => 'Kein Zugriff auf dieses Projekt'], 403);
        }

        // 2. Die E-Mail des neuen Mitglieds validieren
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        // 3. Den User anhand der E-Mail finden
        $newUser = \App\Models\User::where('email', $request->email)->first();

        // 4. Prüfen, ob der User schon Mitglied ist
        if ($project->users()->where('users.id', $newUser->id)->exists()) {
            return response()->json(['message' => 'Dieser User ist bereits Mitglied'], 400);
        }

        // 5. Den User zum Projekt hinzufügen
        $project->users()->attach($newUser->id);

        return response()->json(['message' => 'Mitglied erfolgreich hinzugefügt'], 200);
    }
    public function users(Project $project)
    {
        $user = auth()->user();
        $assignableUsers = collect();

        // 1. Den Ersteller des Projekts hinzufügen
        if ($project->user_id) {
            $owner = \App\Models\User::find($project->user_id);
            if ($owner)
                $assignableUsers->push($owner);
        }

        // 2. Wenn das Projekt einer Gruppe gehört, alle Gruppenmitglieder hinzufügen
        if ($project->group_id) {
            $groupUsers = $project->group->users;
            $assignableUsers = $assignableUsers->merge($groupUsers);
        }

        // 3. Duplikate entfernen
        $assignableUsers = $assignableUsers->unique('id')->values();

        // 4. NEU: Rollen-Prüfung
        $isOwner = ($project->user_id === $user->id);
        $isAdminOrPO = false;

        if ($project->group_id) {
            // Rolle des aktuellen Users in der Gruppe prüfen
            $role = $project->group->users()
                ->where('user_id', $user->id)
                ->first()?->pivot->role;

            if (in_array($role, ['admin', 'product_owner'])) {
                $isAdminOrPO = true;
            }
        }

        // 5. Wenn der User KEIN Admin/PO und NICHT der Ersteller ist,
        //    filtern wir die Liste so, dass nur er selbst übrig bleibt.
        if (!$isOwner && !$isAdminOrPO) {
            $assignableUsers = $assignableUsers->filter(function ($u) use ($user) {
                return $u->id === $user->id;
            })->values();
        }

        return response()->json($assignableUsers);
    }


    // 1. Alle Dateien eines Projekts auflisten (Projektweit + alle Tasks im Projekt)
    public function projectFiles($projectId)
    {
        // 1. Alle Task-IDs ermitteln, die zu diesem Projekt gehören
        $taskIds = \App\Models\Task::whereHas('container', function ($q) use ($projectId) {
            $q->where('project_id', $projectId);
        })->pluck('id');

        // 2. Alle Attachments einsammeln (Projektweit, direkte Tasks & via Chat/Kommentare)
        $attachments = Attachment::with(['user', 'task', 'comment'])
            ->where(function ($query) use ($projectId, $taskIds) {
                $query->where('project_id', $projectId)
                    ->orWhereIn('task_id', $taskIds)
                    ->orWhereHas('comment', function ($q) use ($projectId, $taskIds) {
                        $q->where(function ($sub) use ($projectId, $taskIds) {
                            $sub->where('commentable_type', 'App\Models\Project')
                                ->where('commentable_id', $projectId);
                        })->orWhere(function ($sub) use ($taskIds) {
                            $sub->where('commentable_type', 'App\Models\Task')
                                ->whereIn('commentable_id', $taskIds);
                        });
                    });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($attachments, 200);
    }

    // 2. Einzelne Datei löschen
    public function destroyAttachment($id)
    {
        $attachment = Attachment::findOrFail($id);

        // Datei physisch aus dem Storage löschen
        if (Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        // Datenbankeintrag löschen
        $attachment->delete();

        return response()->json(['message' => 'Datei erfolgreich gelöscht'], 200);
    }
    // Liefert alle archivierten Projekte des Users
    public function archived(Request $request)
    {
        $user = auth()->user();
        $projects = Project::where(function ($query) use ($user) {
            $query->where('user_id', $user->id)
                ->orWhereHas('group', function ($q) use ($user) {
                    $q->whereHas('users', function ($subQuery) use ($user) {
                        $subQuery->where('users.id', $user->id);
                    });
                });
        })
            ->where('is_archived', true)
            ->with('group')
            ->get();

        return response()->json($projects, 200);
    }

    // Archiviert ein Projekt
    public function archive(Project $project)
    {
        $user = auth()->user();
        $hasAccess = false;

        // 1. Ist der User der Ersteller (Besitzer) des Projekts?
        if ($project->user_id === $user->id) {
            $hasAccess = true;
        }
        // 2. Wenn nicht, prüfen wir, ob das Projekt zu einer Gruppe gehört, 
        //    in der der User Mitglied ist (oder Admin/PO).
        elseif ($project->group_id !== null) {
            $groupRole = $project->group->users()
                ->where('user_id', $user->id)
                ->first()?->pivot->role;

            // Erlaube es, wenn der User ein Admin oder Product Owner in der Gruppe ist
            if (in_array($groupRole, ['admin', 'product_owner'])) {
                $hasAccess = true;
            }
        }

        if (!$hasAccess) {
            return response()->json(['message' => 'Keine Berechtigung: Du bist weder der Ersteller, noch Admin/PO der Gruppe.'], 403);
        }

        $project->update(['is_archived' => true]);
        return response()->json(['message' => 'Projekt erfolgreich archiviert.']);
    }
    // 1. Vorlagen auflisten
    public function templates()
    {
        $templates = Project::where('is_template', true)->with('containers.tasks')->get();
        return response()->json($templates, 200);
    }

    // 2. Ein Projekt als Vorlage markieren
    public function markAsTemplate(Project $project)
    {
        $project->update(['is_template' => true]);
        return response()->json(['message' => 'Projekt ist jetzt eine Vorlage.']);
    }

    // 3. Neues Projekt aus einer Vorlage erstellen
    public function storeFromTemplate(Request $request)
    {
        $validated = $request->validate([
            'template_id' => 'required|exists:projects,id',
            'name' => 'required|string|max:255',
        ]);

        $template = Project::with('containers.tasks')->findOrFail($validated['template_id']);

        // Neues Projekt erstellen
        $newProject = auth()->user()->projects()->create([
            'name' => $validated['name'],
            'description' => 'Erstellt aus Vorlage: ' . $template->name,
            'is_template' => false,
        ]);
        $newProject->users()->attach(auth()->id());

        // Struktur kopieren (Spalten und Tasks)
        foreach ($template->containers as $container) {
            $newContainer = $newProject->containers()->create([
                'name' => $container->name,
                'position' => $container->position,
                'force_status' => $container->force_status,
            ]);

            foreach ($container->tasks as $task) {
                $newContainer->tasks()->create([
                    'title' => $task->title,
                    'description' => $task->description,
                    'status' => 'open', // Neue Tasks starten immer als 'open'
                    'position' => $task->position,
                ]);
            }
        }

        return response()->json(['message' => 'Projekt aus Vorlage erstellt!', 'data' => $newProject], 201);
    }
}