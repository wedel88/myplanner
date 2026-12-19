<?php

namespace App\Policies;

use App\Models\Container;
use App\Models\Project;
use App\Models\User;

class ContainerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Container $container): bool
    {
        return $user->can('view', $container->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can('manageContainers', $project);
    }

    public function update(User $user, Container $container): bool
    {
        return $user->can('manageContainers', $container->project);
    }

    public function delete(User $user, Container $container): bool
    {
        return $this->update($user, $container);
    }

    public function reorder(User $user, Container $container): bool
    {
        return $this->update($user, $container);
    }
}
