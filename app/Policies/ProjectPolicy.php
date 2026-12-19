<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        if ($project->group_id !== null) {
            return $this->hasGroupRole($user, $project, [
                'admin',
                'product_owner',
                'member',
            ]);
        }

        return (int) $project->user_id === (int) $user->id
            || $project->users()
                ->where('users.id', $user->id)
                ->exists();
    }

    public function create(User $user, ?Group $group = null): bool
    {
        if ($group === null) {
            return true;
        }

        return $group->users()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'product_owner'])
            ->exists();
    }

    public function update(User $user, Project $project): bool
    {
        if ($project->group_id !== null) {
            return $this->hasGroupRole($user, $project, [
                'admin',
                'product_owner',
            ]);
        }

        return (int) $project->user_id === (int) $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function archive(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function manageContainers(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function manageMembers(User $user, Project $project): bool
    {
        return $project->group_id === null
            && (int) $project->user_id === (int) $user->id;
    }

    public function markAsTemplate(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function useTemplate(User $user, Project $project): bool
    {
        return (bool) $project->is_template
            && $this->view($user, $project);
    }

    private function hasGroupRole(
        User $user,
        Project $project,
        array $roles
    ): bool {
        return $project->group()
            ->whereHas('users', function ($query) use ($user, $roles) {
                $query->where('users.id', $user->id)
                    ->whereIn('group_user.role', $roles);
            })
            ->exists();
    }
}
