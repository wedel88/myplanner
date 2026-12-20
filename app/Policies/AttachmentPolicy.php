<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        if ($attachment->comment_id !== null) {
            $comment = $attachment->comment;

            return $comment !== null
                && $user->can('view', $comment);
        }

        if ($attachment->task_id !== null) {
            $task = $attachment->task;

            return $task !== null
                && $user->can('view', $task);
        }

        if ($attachment->project_id !== null) {
            $project = $attachment->project;

            return $project !== null
                && $user->can('view', $project);
        }

        return false;
    }

    public function create(User $user, Project|Task $target): bool
    {
        return $user->can('view', $target);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        if (! $this->view($user, $attachment)) {
            return false;
        }

        if ($attachment->comment_id !== null) {
            return $user->can('delete', $attachment->comment);
        }

        if ((int) $attachment->user_id === (int) $user->id) {
            return true;
        }

        $project = $attachment->task_id !== null
            ? $attachment->task?->container?->project
            : $attachment->project;

        return $project !== null
            && $user->can('update', $project);
    }
}
