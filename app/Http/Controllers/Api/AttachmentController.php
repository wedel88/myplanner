<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AttachmentController extends Controller
{
    public function storeForTask(Request $request, Task $task)
    {
        Gate::authorize('create', [Attachment::class, $task]);

        return $this->saveAttachment($request, [
            'task_id' => $task->id,
            'project_id' => null,
            'folder' => 'task-attachments',
        ]);
    }

    public function storeForProject(Request $request, Project $project)
    {
        Gate::authorize('create', [Attachment::class, $project]);

        return $this->saveAttachment($request, [
            'task_id' => null,
            'project_id' => $project->id,
            'folder' => 'project-attachments',
        ]);
    }

    private function saveAttachment(Request $request, array $options)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:'.config('attachments.max_size_kb'),
            ],
        ]);

        $file = $request->file('file');
        $disk = config('attachments.disk');

        $path = $file->store($options['folder'], $disk);

        if ($path === false) {
            throw new RuntimeException(
                'Datei konnte nicht gespeichert werden.'
            );
        }

        try {
            $attachment = Attachment::create([
                'user_id' => $request->user()->id,
                'task_id' => $options['task_id'],
                'project_id' => $options['project_id'],
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }

        return response()->json(
            $attachment->load('user'),
            201
        );
    }

    public function download(Attachment $attachment)
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk(config('attachments.disk'));

        abort_unless(
            $disk->exists($attachment->file_path),
            404
        );

        return $disk->download(
            $attachment->file_path,
            $attachment->file_name,
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function destroy(Attachment $attachment)
    {
        Gate::authorize('delete', $attachment);

        $disk = Storage::disk(config('attachments.disk'));

        if ($disk->exists($attachment->file_path)) {
            $disk->delete($attachment->file_path);
        }

        $attachment->delete();

        return response()->json([
            'message' => 'Anhang erfolgreich gelöscht',
        ], 200);
    }
}
