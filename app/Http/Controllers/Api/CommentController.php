<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CommentController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Comment::class);

        $validated = $request->validate([
            'commentable_type' => 'required|string',
            'commentable_id' => 'required|integer',
        ]);

        $commentable = $this->resolveCommentable(
            $validated['commentable_type'],
            $validated['commentable_id']
        );

        Gate::authorize('view', $commentable);

        $comments = $commentable->comments()
            ->with(['user', 'attachments'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json($comments, 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'commentable_type' => 'required|string',
            'commentable_id' => 'required|integer',
            'content' => 'nullable|string|required_without:file',
            'file' => [
                'nullable',
                'file',
                'max:'.config('attachments.max_size_kb'),
            ],
        ]);

        $commentable = $this->resolveCommentable(
            $validated['commentable_type'],
            $validated['commentable_id']
        );

        Gate::authorize('create', [Comment::class, $commentable]);

        $path = null;

        try {
            $comment = DB::transaction(function () use ($request, $validated, $commentable, &$path) {
                $comment = $commentable->comments()->create([
                    'user_id' => $request->user()->id,
                    'content' => $validated['content'] ?? '',
                ]);

                if ($request->hasFile('file')) {
                    $file = $request->file('file');

                    $path = $file->store(
                        'comment-attachments',
                        config('attachments.disk')
                    );

                    if ($path === false) {
                        throw new RuntimeException(
                            'Datei konnte nicht gespeichert werden.'
                        );
                    }

                    Attachment::create([
                        'user_id' => $request->user()->id,
                        'comment_id' => $comment->id,
                        'project_id' => $commentable instanceof Project
                            ? $commentable->id
                            : null,
                        'task_id' => $commentable instanceof Task
                            ? $commentable->id
                            : null,
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }

                return $comment;
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk(config('attachments.disk'))->delete($path);
            }

            throw $exception;
        }

        return response()->json(
            $comment->load(['user', 'attachments']),
            201
        );
    }

    public function update(Request $request, Comment $comment)
    {
        Gate::authorize('update', $comment);

        $validated = $request->validate([
            'content' => 'required|string',
        ]);

        $comment->update([
            'content' => $validated['content'],
        ]);

        return response()->json(
            $comment->load(['user', 'attachments']),
            200
        );
    }

    public function destroy(Comment $comment)
    {
        Gate::authorize('delete', $comment);

        $paths = DB::transaction(function () use ($comment) {
            $paths = $comment->attachments()
                ->pluck('file_path')
                ->all();

            $comment->attachments()->delete();

            $comment->delete();

            return $paths;
        });

        if ($paths !== []) {
            Storage::disk(config('attachments.disk'))->delete($paths);
        }

        return response()->json([
            'message' => 'Kommentar gelöscht',
        ], 200);
    }

    private function resolveCommentable(
        string $type,
        int $id
    ): Project|Task {
        $modelClass = match (strtolower($type)) {
            'project',
            'app\\models\\project' => Project::class,

            'task',
            'app\\models\\task' => Task::class,

            default => throw ValidationException::withMessages([
                'commentable_type' => [
                    'Nur Projekte und Aufgaben sind zulässig.',
                ],
            ]),
        };

        return $modelClass::findOrFail($id);
    }
}
