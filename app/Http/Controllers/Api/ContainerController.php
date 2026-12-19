<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ContainerController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Container::class);

        $validated = $request->validate([
            'project_id' => 'sometimes|required|integer|exists:projects,id',
        ]);

        $query = Container::query()
            ->whereHas('project', function ($query) use ($request) {
                $query->accessibleBy($request->user());
            });

        if (isset($validated['project_id'])) {
            $project = Project::findOrFail($validated['project_id']);

            Gate::authorize('view', $project);

            $query->where('project_id', $project->id);
        }

        $containers = $query->with([
            'tasks' => function ($query) {
                $query->orderBy('position');
            },
            'tasks.subtasks',
        ])
            ->orderBy('position')
            ->get();

        return response()->json($containers, 200);
    }

    public function store(Request $request)
    {
        $routeProjectId = $request->route('project');

        $validated = $request->validate([
            'project_id' => $routeProjectId !== null
                ? 'sometimes|required|integer|exists:projects,id'
                : 'required|integer|exists:projects,id',
            'name' => 'required|string|max:255',
            'position' => 'nullable|integer',
            'force_status' => 'nullable|string|in:open,in_progress,completed,closed_incomplete',
        ]);

        if ($routeProjectId !== null) {
            if (
                isset($validated['project_id'])
                && (int) $validated['project_id'] !== (int) $routeProjectId
            ) {
                return response()->json([
                    'message' => 'Widersprüchliche Projektzuordnung.',
                ], 422);
            }

            $validated['project_id'] = $routeProjectId;
        }

        $project = Project::findOrFail($validated['project_id']);

        Gate::authorize('create', [Container::class, $project]);

        $container = $project->containers()->create($validated);

        return response()->json([
            'message' => 'Container erfolgreich erstellt!',
            'data' => $container,
        ], 201);
    }

    public function show(Container $container)
    {
        Gate::authorize('view', $container);

        return response()->json(
            $container->load('tasks'),
            200
        );
    }

    public function update(Request $request, Container $container)
    {
        Gate::authorize('update', $container);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'position' => 'sometimes|integer',
            'force_status' => 'nullable|string|in:open,in_progress,completed,closed_incomplete',
        ]);

        $container->update($validated);

        return response()->json([
            'message' => 'Container aktualisiert',
            'data' => $container,
        ], 200);
    }

    public function destroy(Container $container)
    {
        Gate::authorize('delete', $container);

        $container->delete();

        return response()->json([
            'message' => 'Container gelöscht',
        ], 200);
    }

    public function reorder(Request $request, Container $container)
    {
        Gate::authorize('reorder', $container);

        $validated = $request->validate([
            'position' => 'required|integer',
        ]);

        $container->update([
            'position' => $validated['position'],
        ]);

        return response()->json([
            'success' => true,
        ]);
    }

    public function updatePosition(Request $request, Container $container)
    {
        return $this->reorder($request, $container);
    }
}
