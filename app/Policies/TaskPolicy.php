<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Task $task): bool
    {
        return $user->can('view', $task->container->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $user->can('update', $task->container->project);
    }

    public function assign(User $user, Task $task): bool
    {
        return $user->can('update', $task->container->project);
    }

    public function claim(User $user, Task $task): bool
    {
        return $this->view($user, $task)
            && $task->assigned_user_id === null;
    }

    public function changeStatus(User $user, Task $task): bool
    {
        if (! $this->view($user, $task)) {
            return false;
        }

        return $this->assign($user, $task)
            || (
                $task->assigned_user_id !== null
                && (int) $task->assigned_user_id === (int) $user->id
            );
    }

    public function move(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }

    public function reorder(User $user, Task $task): bool
    {
        return $this->update($user, $task);
    }
}
