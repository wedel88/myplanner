<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    /**
     * Stellt die zentrale Aufgaben- und Zeitlogik bereit.
     */
    public function __construct(
        private readonly TaskLifecycleService $lifecycle
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Task::class);

        $validated = $request->validate([
            'container_id' => 'sometimes|required|integer|exists:containers,id',
        ]);

        $query = Task::accessibleBy($request->user());

        if (isset($validated['container_id'])) {
            $container = Container::findOrFail(
                $validated['container_id']
            );

            Gate::authorize('view', $container);

            $query->where('container_id', $container->id);
        }

        return response()->json(
            $query->with('subtasks', 'comments')
                ->orderBy('position')
                ->get(),
            200
        );
    }

    public function store(Request $request)
    {
        $routeContainerId = $request->route('container');

        $validated = $request->validate([
            'container_id' => $routeContainerId !== null
                ? 'sometimes|required|integer|exists:containers,id'
                : 'required|integer|exists:containers,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => [
                'nullable',
                Rule::in(Task::MANUAL_STATUSES),
            ],
            'is_ready' => 'sometimes|boolean',
            'planned_start_at' => 'nullable|date',
            'planned_start_has_time' => 'sometimes|boolean',
            'due_at' => 'nullable|date',
            'due_has_time' => 'sometimes|boolean',
            'recurrence' => 'sometimes|string|in:none,daily,weekly,monthly',
            'recurrence_day_of_week' => 'nullable|integer|between:1,7',
            'recurrence_day_of_month' => 'nullable|integer|between:1,31',
            'recurrence_ends_at' => 'nullable|date_format:Y-m-d',
            'recurrence_last_day_of_month' => 'sometimes|boolean',
            'cancellation_reason' => 'nullable|string|max:5000',
            'assigned_user_id' => 'nullable|integer|exists:users,id',
        ]);

        if ($routeContainerId !== null) {
            if ($routeContainerId instanceof Container) {
                $routeContainerId = $routeContainerId->id;
            }

            if (
                isset($validated['container_id'])
                && (int) $validated['container_id'] !== (int) $routeContainerId
            ) {
                throw ValidationException::withMessages([
                    'container_id' => 'Widersprüchliche Containerzuordnung.',
                ]);
            }

            $validated['container_id'] = $routeContainerId;
        }

        return DB::transaction(function () use ($request, $validated) {
            $container = Container::findOrFail(
                $validated['container_id']
            );

            $project = $container->project;
            $user = $request->user();

            Gate::authorize('create', [Task::class, $project]);

            $canManage = $user->can('update', $project);

            $assigneeId = $validated['assigned_user_id'] ?? null;

            if ($assigneeId !== null) {
                abort_unless(
                    $canManage || (int) $assigneeId === (int) $user->id,
                    403,
                    'Keine Berechtigung zur Aufgabenzuweisung.'
                );

                $this->validateAssignee($project, (int) $assigneeId);
            }

            $status = $container->force_status
                ?? $validated['status']
                ?? 'open';

            if ($status !== 'open' && ! $canManage) {
                abort_unless(
                    $assigneeId !== null
                    && (int) $assigneeId === (int) $user->id,
                    403,
                    'Keine Berechtigung zur Statusänderung.'
                );
            }

            // Prüft den effektiven Status einschließlich
            // eines erzwungenen Status der Kanban-Spalte.
            $reason = $validated['cancellation_reason'] ?? null;

            $this->lifecycle->validateCancellation(
                null,
                $status,
                $reason
            );

            unset($validated['cancellation_reason']);

            $validated['status'] = $status;
            $validated['is_ready'] = $validated['is_ready'] ?? false;

            // Normalisiert ausdrücklich eingegebene Zeitwerte.
            $validated = $this->lifecycle->normalizeSchedule($validated);

            $task = $container->tasks()->make($validated);
            // Prüft die vollständige Zeit- und Wiederholungsplanung.
            $this->lifecycle->validateSchedule($task);

            // Automatische Statuswerte nur in aktiven Projekten.
            if (
                ! $project->is_archived
                && ! $project->is_template
                && $project->completed_at === null
            ) {
                $task->status = $this->lifecycle->resolveStatus($task);
            }

            $task->save();

            // Status und Abbruchhistorie gemeinsam speichern.
            $this->lifecycle->recordCancellation(
                $task,
                $user,
                null,
                $reason
            );

            return response()->json([
                'message' => 'Aufgabe erfolgreich erstellt!',
                'data' => $task->load('subtasks'),
            ], 201);
        });
    }

    public function show(Task $task)
    {
        Gate::authorize('view', $task);

        return response()->json(
            $task->load('subtasks', 'comments', 'attachments'),
            200
        );
    }

    public function update(Request $request, Task $task)
    {
        Gate::authorize('update', $task);

        $validated = $request->validate([
            'container_id' => 'sometimes|required|integer|exists:containers,id',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'status' => [
                'sometimes',
                'required',
                Rule::in(Task::MANUAL_STATUSES),
            ],
            'is_ready' => 'sometimes|boolean',
            'planned_start_at' => 'nullable|date',
            'planned_start_has_time' => 'sometimes|boolean',
            'due_at' => 'nullable|date',
            'due_has_time' => 'sometimes|boolean',
            'recurrence' => 'sometimes|string|in:none,daily,weekly,monthly',
            'recurrence_day_of_week' => 'nullable|integer|between:1,7',
            'recurrence_day_of_month' => 'nullable|integer|between:1,31',
            'recurrence_ends_at' => 'nullable|date_format:Y-m-d',
            'recurrence_last_day_of_month' => 'sometimes|boolean',
            'cancellation_reason' => 'nullable|string|max:5000',
            'assigned_user_id' => 'nullable|integer|exists:users,id',
        ]);

        return DB::transaction(function () use ($request, $task, $validated) {
            $task = Task::query()
                ->lockForUpdate()
                ->findOrFail($task->id);

            Gate::authorize('update', $task);

            $user = $request->user();
            $project = $task->container->project;

            $oldAssigneeId = $task->assigned_user_id === null
                ? null
                : (int) $task->assigned_user_id;

            $newAssigneeId = $oldAssigneeId;

            if (array_key_exists('assigned_user_id', $validated)) {
                $newAssigneeId = $validated['assigned_user_id'] === null
                    ? null
                    : (int) $validated['assigned_user_id'];
            }

            $claiming = false;

            if ($newAssigneeId !== $oldAssigneeId) {
                if (! $user->can('assign', $task)) {
                    abort_unless(
                        $newAssigneeId === (int) $user->id,
                        403,
                        'Keine Berechtigung zur Aufgabenzuweisung.'
                    );

                    Gate::authorize('claim', $task);

                    $claiming = true;
                }

                if ($newAssigneeId !== null) {
                    $this->validateAssignee($project, $newAssigneeId);
                }
            }

            if (
                isset($validated['container_id'])
                && (int) $validated['container_id'] !== (int) $task->container_id
            ) {
                Gate::authorize('move', $task);

                $targetContainer = $this->resolveTargetContainer(
                    $task,
                    (int) $validated['container_id']
                );

                if ($targetContainer->force_status !== null) {
                    $validated['status'] = $targetContainer->force_status;
                }

                $validated['is_ready'] = false;
            }

            if (
                isset($validated['status'])
                && $validated['status'] !== $task->status
                && ! $claiming
            ) {
                Gate::authorize('changeStatus', $task);
            }

            $previousStatus = $task->status;
            $newStatus = $validated['status'] ?? $previousStatus;
            $reason = $validated['cancellation_reason'] ?? null;

            // Prüft den Abbruch erst nach der Berechtigungsprüfung
            // und berücksichtigt erzwungene Spaltenstatus.
            $this->lifecycle->validateCancellation(
                $previousStatus,
                $newStatus,
                $reason
            );

            unset($validated['cancellation_reason']);

            $validated = $this->lifecycle->normalizeSchedule(
                $validated,
                $task
            );

            $task->fill($validated);
            // Berücksichtigt neue und bereits gespeicherte Datumswerte.
            $this->lifecycle->validateSchedule($task);
            $this->lifecycle->synchronizeRecurrenceProgress($task);

            // Berechnet den zeitabhängigen Status anhand
            // der aktualisierten Zeitplanung.
            if (
                ! $project->is_archived
                && ! $project->is_template
                && $project->completed_at === null
            ) {
                $task->status = $this->lifecycle->resolveStatus($task);
            }

            $task->save();

            $this->lifecycle->recordCancellation(
                $task,
                $user,
                $previousStatus,
                $reason
            );

            return response()->json([
                'message' => 'Aufgabe aktualisiert',
                'data' => $task->load('subtasks'),
            ], 200);
        });
    }

    public function destroy(Task $task)
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->json([
            'message' => 'Aufgabe gelöscht',
        ], 200);
    }

    /**
     * Verschiebt eine Aufgabe innerhalb ihres Projekts
     * und berücksichtigt Status- und Abbruchregeln.
     */
    public function move(Request $request, Task $task)
    {
        Gate::authorize('move', $task);

        $validated = $request->validate([
            'container_id' => 'required|integer|exists:containers,id',
            'position' => 'nullable|integer',
            'cancellation_reason' => 'nullable|string|max:5000',
        ]);

        return DB::transaction(function () use ($request, $task, $validated) {
            // Verhindert konkurrierende Statusänderungen
            // während des Verschiebens.
            $task = Task::query()
                ->lockForUpdate()
                ->findOrFail($task->id);

            Gate::authorize('move', $task);

            $targetContainer = $this->resolveTargetContainer(
                $task,
                (int) $validated['container_id']
            );

            $previousStatus = $task->status;

            $newStatus = $targetContainer->force_status
                ?? $previousStatus;

            // Auch erzwungene Spaltenstatus dürfen
            // die Statusberechtigung nicht umgehen.
            if ($newStatus !== $previousStatus) {
                Gate::authorize('changeStatus', $task);
            }

            $reason = $validated['cancellation_reason'] ?? null;

            $this->lifecycle->validateCancellation(
                $previousStatus,
                $newStatus,
                $reason
            );

            $task->fill([
                'container_id' => $targetContainer->id,
                'position' => $validated['position'] ?? 0,
                'status' => $newStatus,
                'is_ready' => false,
            ]);

            $project = $targetContainer->project;

            if (
                ! $project->is_archived
                && ! $project->is_template
                && $project->completed_at === null
            ) {
                $task->status = $this->lifecycle->resolveStatus($task);
            }

            $task->save();

            // Ein fehlgeschlagener Historieneintrag führt
            // zum Rollback der gesamten Verschiebung.
            $this->lifecycle->recordCancellation(
                $task,
                $request->user(),
                $previousStatus,
                $reason
            );

            return response()->json([
                'message' => 'Task verschoben',
                'new_status' => $task->status,
                'is_ready' => false,
            ]);
        });
    }

    public function reorder(Request $request, Task $task)
    {
        Gate::authorize('reorder', $task);

        $validated = $request->validate([
            'position' => 'required|integer',
        ]);

        $task->update([
            'position' => $validated['position'],
        ]);

        return response()->json([
            'success' => true,
        ]);
    }

    private function resolveTargetContainer(
        Task $task,
        int $containerId
    ): Container {
        $container = Container::findOrFail($containerId);

        Gate::authorize('view', $container);

        if (
            (int) $container->project_id
            !== (int) $task->container->project_id
        ) {
            throw ValidationException::withMessages([
                'container_id' => 'Aufgaben können nicht projektübergreifend verschoben werden.',
            ]);
        }

        return $container;
    }

    private function validateAssignee(
        Project $project,
        int $userId
    ): void {
        $assignee = User::findOrFail($userId);

        if (! $assignee->can('view', $project)) {
            throw ValidationException::withMessages([
                'assigned_user_id' => 'Der Benutzer hat keinen Zugriff auf dieses Projekt.',
            ]);
        }
    }
}
