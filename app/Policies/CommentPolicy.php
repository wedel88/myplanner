<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Comment $comment): bool
    {
        if (
            ! in_array($comment->commentable_type, [
                Project::class,
                Task::class,
            ], true)
        ) {
            return false;
        }

        $commentable = $comment->commentable;

        return $commentable !== null
            && $user->can('view', $commentable);
    }

    public function create(User $user, Project|Task $commentable): bool
    {
        return $user->can('view', $commentable);
    }

    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id !== null
            && (int) $comment->user_id === (int) $user->id
            && $this->view($user, $comment);
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->update($user, $comment);
    }
}
