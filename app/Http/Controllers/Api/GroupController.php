<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GroupController extends Controller
{
    // 1. Alle Gruppen abrufen
    public function index()
    {
        Gate::authorize('viewAny', Group::class);

        $user = Auth::user();
        $groups = $user->groups()
            ->with(['owner', 'users', 'projects'])
            ->get();

        return response()->json($groups, 200);
    }

    // 2. Neue Gruppe erstellen (Hier lag der Fehler: store fehlte!)
    public function store(Request $request)
    {
        Gate::authorize('create', Group::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($validated) {
            $group = Group::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'created_by_user_id' => Auth::id(),
            ]);

            $group->users()->attach(Auth::id(), [
                'role' => 'admin',
            ]);

            return response()->json([
                'message' => 'Gruppe erfolgreich erstellt!',
                'data' => $group->load('users'),
            ], 201);
        });
    }

    // 3. Gruppendetails anzeigen
    public function show($id)
    {
        $group = Group::findOrFail($id);

        Gate::authorize('view', $group);

        return response()->json(
            $group->load(['owner', 'users', 'projects']),
            200
        );
    }

    // 4. Mitglied zur Gruppe hinzufügen
    // Mitglied hinzufügen oder einladen
    public function addMember(Request $request, Group $group)
    {
        return DB::transaction(function () use ($request, $group) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('addMember', $group);

            $validated = $request->validate([
                'email' => 'required|email|exists:users,email',
                'role' => 'required|in:admin,product_owner,member',
            ]);

            if ($validated['role'] !== 'member') {
                Gate::authorize('updateMemberRole', $group);
            }

            $user = User::where('email', $validated['email'])
                ->firstOrFail();

            if ($group->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'message' => 'User ist bereits in der Gruppe.',
                ], 422);
            }

            $group->users()->attach($user->id, [
                'role' => $validated['role'],
            ]);

            return response()->json([
                'message' => 'Erfolgreich hinzugefügt!',
            ]);
        });
    }

    // Rolle eines Mitglieds aktualisieren
    public function updateMemberRole(
        Request $request,
        Group $group,
        $userId
    ) {
        return DB::transaction(function () use ($request, $group, $userId) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('updateMemberRole', $group);

            $validated = $request->validate([
                'role' => 'required|in:admin,product_owner,member',
            ]);

            $member = $group->users()
                ->where('users.id', $userId)
                ->firstOrFail();

            if (
                $member->pivot->role === 'admin'
                && $validated['role'] !== 'admin'
                && $group->users()->wherePivot('role', 'admin')->count() <= 1
            ) {
                return response()->json([
                    'message' => 'Die Gruppe muss mindestens einen Admin behalten.',
                ], 422);
            }

            $group->users()->updateExistingPivot($member->id, [
                'role' => $validated['role'],
            ]);

            return response()->json([
                'message' => 'Rolle aktualisiert!',
            ]);
        });
    }

    // Mitglied entfernen
    public function removeMember(Group $group, User $user)
    {
        return DB::transaction(function () use ($group, $user) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('removeMember', $group);

            $member = $group->users()
                ->where('users.id', $user->id)
                ->firstOrFail();

            if (
                $member->pivot->role === 'admin'
                && $group->users()->wherePivot('role', 'admin')->count() <= 1
            ) {
                return response()->json([
                    'message' => 'Die Gruppe muss mindestens einen Admin behalten.',
                ], 422);
            }

            $group->users()->detach($member->id);

            return response()->json([
                'message' => 'Mitglied erfolgreich entfernt.',
            ], 200);
        });
    }

    public function getMembers(Group $group)
    {
        Gate::authorize('view', $group);

        return response()->json($group->users()->get(), 200);
    }

    public function update(Request $request, Group $group)
    {
        return DB::transaction(function () use ($request, $group) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('update', $group);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
            ]);

            $group->update($validated);

            return response()->json($group, 200);
        });
    }

    public function destroy(Group $group)
    {
        return DB::transaction(function () use ($group) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('delete', $group);

            if ($group->projects()->exists()) {
                return response()->json([
                    'message' => 'Die Gruppe enthält noch Projekte.',
                ], 422);
            }

            $group->users()->detach();
            $group->delete();

            return response()->json([
                'message' => 'Gruppe gelöscht',
            ], 200);
        });
    }

    // Liefert alle Projekte, auf die der User Zugriff hat und die noch keiner Gruppe zugewiesen sind
    public function availableProjects()
    {
        Gate::authorize('viewAny', Group::class);

        $projects = Project::query()
            ->where('user_id', Auth::id())
            ->whereNull('group_id')
            ->get();

        return response()->json($projects, 200);
    }

    // Ordnet ein bestehendes Projekt einer Gruppe zu (Nur Admin & Product Owner)
    // Ordnet ein bestehendes Projekt einer Gruppe zu
    public function assignProject(Request $request, Group $group)
    {
        return DB::transaction(function () use ($request, $group) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('manageProjects', $group);

            $validated = $request->validate([
                'project_id' => 'required|integer',
            ]);

            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($validated['project_id']);

            abort_unless(
                $project->user_id === Auth::id(),
                403,
                'Nur der Projektbesitzer darf das Projekt zuweisen.'
            );

            if ($project->group_id !== null) {
                return response()->json([
                    'message' => 'Das Projekt gehört bereits einer Gruppe an.',
                ], 422);
            }

            $project->update([
                'group_id' => $group->id,
            ]);

            return response()->json([
                'message' => 'Projekt erfolgreich zur Gruppe hinzugefügt.',
                'data' => $project->load('group'),
            ], 200);
        });
    }

    // Entfernt ein Projekt aus der Gruppe
    public function removeProject(Group $group, Project $project)
    {
        return DB::transaction(function () use ($group, $project) {
            $group = Group::query()
                ->lockForUpdate()
                ->findOrFail($group->id);

            Gate::authorize('manageProjects', $group);

            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($project->id);

            abort_unless(
                $project->group_id === $group->id,
                404
            );

            abort_unless(
                $project->user_id === Auth::id(),
                403,
                'Nur der Projektbesitzer darf die Zuordnung aufheben.'
            );

            $project->update([
                'group_id' => null,
            ]);

            return response()->json([
                'message' => 'Projekt erfolgreich aus der Gruppe entfernt.',
                'data' => $project,
            ], 200);
        });
    }
}
