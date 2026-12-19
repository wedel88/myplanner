<?php

namespace App\Policies;

use App\Models\Subtask;
use App\Models\Task;
use App\Models\User;

class SubtaskPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Subtask $subtask): bool
    {
        return $user->can('view', $subtask->task);
    }

    public function create(User $user, Task $task): bool
    {
        return $user->can('update', $task);
    }

    public function update(User $user, Subtask $subtask): bool
    {
        return $user->can('update', $subtask->task);
    }

    public function delete(User $user, Subtask $subtask): bool
    {
        return $this->update($user, $subtask);
    }
}
