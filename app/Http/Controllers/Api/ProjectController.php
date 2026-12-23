<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    // Alle Projekte abrufen
    public function index()
    {
        Gate::authorize('viewAny', Project::class);

        $projects = Project::accessibleBy(auth()->user())
            ->where('is_archived', false)
            ->with('group')
            ->get();

        return response()->json($projects, 200);
    }

    // Liefert alle archivierten Projekte des Users
    public function archived(Request $request)
    {
        Gate::authorize('viewAny', Project::class);

        $projects = Project::accessibleBy(auth()->user())
            ->where('is_archived', true)
            ->with('group')
            ->get();

        return response()->json($projects, 200);
    }

    // Ein einzelnes Projekt mit Containern und Aufgaben anzeigen
    public function show(Project $project)
    {
        Gate::authorize('view', $project);

        $project->load([
            'group',
            'attachments.user',
            'containers.tasks.attachments.user',
        ]);

        return response()->json($project, 200);
    }

    // Ein Projekt löschen
    public function destroy(Project $project)
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return response()->json(['message' => 'Projekt gelöscht'], 200);
    }

    public function getContainersWithTasks(Project $project)
    {
        Gate::authorize('view', $project);
        // Wir laden Container und Tasks
        $containers = $project->containers()
            ->orderBy('position')
            ->with([
                'tasks' => function ($query) {
                    $query->orderBy('position');
                },
                'tasks.subtasks',
                'tasks.attachments.user',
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
        Gate::authorize('update', $project);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'sort_order' => 'sometimes|integer',
            'group_id' => 'sometimes|nullable|integer',
            'is_template' => 'sometimes|boolean',
            'due_at' => 'nullable|date',
        ]);

        if (array_key_exists('group_id', $validated)) {
            if (
                ($validated['group_id'] === null) !== ($project->group_id === null)
                || (int) $validated['group_id'] !== (int) $project->group_id
            ) {
                abort(422, 'Gruppenzuordnung über die Gruppenverwaltung ändern.');
            }

            unset($validated['group_id']);
        }

        return DB::transaction(function () use ($project, $validated) {
            // Synchronisiert Projektänderungen mit der
            // automatischen Wiederholungsgenerierung.
            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($project->id);

            Gate::authorize('update', $project);

            $wasTemplate = $project->is_template;

            $project->update($validated);

            // Beim Verlassen des Vorlagenstatus keine Aufgaben
            // aus dem bewusst inaktiven Zeitraum nachholen.
            if (
                $wasTemplate
                && ! $project->is_template
                && ! $project->is_archived
                && $project->completed_at === null
            ) {
                app(TaskLifecycleService::class)
                    ->resumeProjectRecurrences($project);
            }

            return response()->json([
                'message' => 'Projekt erfolgreich aktualisiert!',
                'data' => $project->load('group'),
            ], 200);
        }, 3);

    }

    // Projekte neu sortieren (für die manuelle Priorisierung per Drag & Drop)
    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'project_ids' => 'required|array|min:1',
            'project_ids.*' => 'required|integer|distinct|exists:projects,id',
        ]);

        return DB::transaction(function () use ($validated) {
            $projects = Project::whereIn('id', $validated['project_ids'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($validated['project_ids'] as $projectId) {
                Gate::authorize('update', $projects->get($projectId));
            }

            foreach ($validated['project_ids'] as $index => $projectId) {
                $projects->get($projectId)->update([
                    'sort_order' => $index,
                ]);
            }

            return response()->json([
                'message' => 'Reihenfolge erfolgreich aktualisiert!',
            ], 200);
        });
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'group_id' => 'nullable|exists:groups,id',
            'is_template' => 'sometimes|boolean',
            'due_at' => 'nullable|date',
        ]);

        return DB::transaction(function () use ($validated) {
            $group = isset($validated['group_id'])
                ? Group::lockForUpdate()->findOrFail($validated['group_id'])
                : null;

            Gate::authorize('create', [Project::class, $group]);

            $project = auth()->user()->projects()->create($validated);

            $project->users()->attach(auth()->id());

            return response()->json($project->load('group'), 201);
        });
    }

    public function addMember(Request $request, Project $project)
    {
        Gate::authorize('manageMembers', $project);

        $validated = $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $newUser = User::where('email', $validated['email'])
            ->firstOrFail();

        $project->users()->syncWithoutDetaching([$newUser->id]);

        return response()->json([
            'message' => 'Mitglied erfolgreich hinzugefügt',
        ], 200);
    }

    public function users(Project $project)
    {
        Gate::authorize('view', $project);

        if ($project->group_id !== null) {
            return response()->json(
                $project->group->users()->get()
            );
        }

        $users = $project->users()->get();

        if ($project->owner) {
            $users->push($project->owner);
        }

        return response()->json(
            $users->unique('id')->values()
        );
    }

    // 1. Alle Dateien eines Projekts auflisten (Projektweit + alle Tasks im Projekt)
    public function projectFiles($projectId)
    {
        $project = Project::findOrFail($projectId);

        Gate::authorize('view', $project);
        // 1. Alle Task-IDs ermitteln, die zu diesem Projekt gehören
        $taskIds = Task::whereHas('container', function ($q) use ($projectId) {
            $q->where('project_id', $projectId);
        })->pluck('id');

        // 2. Alle Attachments einsammeln (Projektweit, direkte Tasks & via Chat/Kommentare)
        $attachments = Attachment::with(['user', 'task', 'comment'])
            ->where(function ($query) use ($projectId, $taskIds) {
                $query->where('project_id', $projectId)
                    ->orWhereIn('task_id', $taskIds)
                    ->orWhereHas('comment', function ($q) use ($projectId, $taskIds) {
                        $q->where(function ($sub) use ($projectId) {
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

    // Archiviert ein Projekt
    /**
     * Archiviert ein Projekt und pausiert dadurch
     * seine automatischen Aufgabenprozesse.
     */
    public function archive(Project $project)
    {
        Gate::authorize('archive', $project);

        return DB::transaction(function () use ($project) {
            // Verwendet dieselbe Projektsperre wie der
            // Recurring-Command.
            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($project->id);

            Gate::authorize('archive', $project);

            $project->update([
                'is_archived' => true,
            ]);

            return response()->json([
                'message' => 'Projekt erfolgreich archiviert.',
            ]);
        }, 3);
    }

    // 1. Vorlagen auflisten
    public function templates()
    {
        Gate::authorize('viewAny', Project::class);

        $templates = Project::accessibleBy(auth()->user())
            ->where('is_template', true)
            ->with('containers.tasks')
            ->get();

        return response()->json($templates, 200);
    }

    // 2. Ein Projekt als Vorlage markieren
    /**
     * Markiert ein Projekt als Vorlage und verhindert
     * weitere automatische Wiederholungsinstanzen.
     */
    public function markAsTemplate(Project $project)
    {
        Gate::authorize('markAsTemplate', $project);

        return DB::transaction(function () use ($project) {
            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($project->id);

            Gate::authorize('markAsTemplate', $project);

            $project->update([
                'is_template' => true,
            ]);

            return response()->json([
                'message' => 'Projekt ist jetzt eine Vorlage.',
            ]);
        }, 3);
    }

    // 3. Neues Projekt aus einer Vorlage erstellen
    public function storeFromTemplate(Request $request)
    {
        $validated = $request->validate([
            'template_id' => 'required|exists:projects,id',
            'name' => 'required|string|max:255',
        ]);

        $template = Project::findOrFail($validated['template_id']);

        Gate::authorize('useTemplate', $template);
        Gate::authorize('create', Project::class);

        return DB::transaction(function () use ($template, $validated) {
            $template->load('containers.tasks');

            $newProject = auth()->user()->projects()->create([
                'name' => $validated['name'],
                'description' => 'Erstellt aus Vorlage: '.$template->name,
                'is_template' => false,
            ]);

            $newProject->users()->attach(auth()->id());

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
                        'status' => 'open',
                        'position' => $task->position,
                    ]);
                }
            }

            return response()->json([
                'message' => 'Projekt aus Vorlage erstellt!',
                'data' => $newProject,
            ], 201);
        });
    }
}
