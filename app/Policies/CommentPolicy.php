<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class CommentPolicy
{
    /**
     * Erlaubt den Zugriff auf die Kommentarfunktion.
     * Die konkrete Ressourcenprüfung erfolgt separat.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Kommentare sind nur innerhalb zugänglicher
     * Projekte und Aufgaben sichtbar.
     */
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

    /**
     * Erlaubt Kommentare innerhalb zugänglicher Ressourcen.
     */
    public function create(
        User $user,
        Project|Task $commentable
    ): bool {
        return $user->can('view', $commentable);
    }

    /**
     * Nur eigene normale Kommentare dürfen bearbeitet werden.
     * Geschützte Historieneinträge bleiben unverändert.
     */
    public function update(
        User $user,
        Comment $comment
    ): bool {
        return ! $comment->isProtected()
            && $comment->user_id !== null
            && (int) $comment->user_id === (int) $user->id
            && $this->view($user, $comment);
    }

    /**
     * Für das Löschen gelten dieselben Schutzregeln
     * wie für die Bearbeitung.
     */
    public function delete(
        User $user,
        Comment $comment
    ): bool {
        return $this->update($user, $comment);
    }
}
