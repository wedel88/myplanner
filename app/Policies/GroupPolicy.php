<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;

class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, [
            'admin',
            'product_owner',
            'member',
        ]);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, ['admin']);
    }

    public function delete(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, ['admin']);
    }

    public function addMember(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, [
            'admin',
            'product_owner',
        ]);
    }

    public function updateMemberRole(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, ['admin']);
    }

    public function removeMember(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, ['admin']);
    }

    public function manageProjects(User $user, Group $group): bool
    {
        return $this->hasRole($user, $group, [
            'admin',
            'product_owner',
        ]);
    }

    private function hasRole(
        User $user,
        Group $group,
        array $roles
    ): bool {
        return $group->users()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', $roles)
            ->exists();
    }
}
