<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Container;
use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $productOwner;

    private User $member;

    private User $outsider;

    private Group $group;

    private Project $groupProject;

    private Project $personalProject;

    private Task $groupTask;

    private Task $personalTask;

    private Comment $projectComment;

    private Comment $taskComment;

    private Comment $personalComment;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('attachments.disk'));

        $this->admin = User::factory()->create();
        $this->productOwner = User::factory()->create();
        $this->member = User::factory()->create();
        $this->outsider = User::factory()->create();

        $this->group = Group::create([
            'name' => 'Testgruppe',
            'created_by_user_id' => $this->admin->id,
        ]);

        $this->group->users()->attach([
            $this->admin->id => ['role' => 'admin'],
            $this->productOwner->id => ['role' => 'product_owner'],
            $this->member->id => ['role' => 'member'],
        ]);

        $this->groupProject = Project::create([
            'name' => 'Gruppenprojekt',
            'user_id' => $this->admin->id,
            'group_id' => $this->group->id,
        ]);

        $this->personalProject = Project::create([
            'name' => 'Persönliches Projekt',
            'user_id' => $this->admin->id,
        ]);

        $groupContainer = Container::create([
            'project_id' => $this->groupProject->id,
            'name' => 'Gruppenaufgaben',
            'position' => 0,
        ]);

        $personalContainer = Container::create([
            'project_id' => $this->personalProject->id,
            'name' => 'Persönliche Aufgaben',
            'position' => 0,
        ]);

        $this->groupTask = Task::create([
            'container_id' => $groupContainer->id,
            'title' => 'Gruppenaufgabe',
            'status' => 'open',
            'assigned_user_id' => $this->admin->id,
            'position' => 0,
        ]);

        $this->personalTask = Task::create([
            'container_id' => $personalContainer->id,
            'title' => 'Persönliche Aufgabe',
            'status' => 'open',
            'position' => 0,
        ]);

        $this->projectComment = $this->groupProject
            ->comments()->create([
                'user_id' => $this->member->id,
                'content' => 'Projektkommentar',
            ]);

        $this->taskComment = $this->groupTask
            ->comments()->create([
                'user_id' => $this->member->id,
                'content' => 'Aufgabenkommentar',
            ]);

        $this->personalComment = $this->personalProject
            ->comments()->create([
                'user_id' => $this->admin->id,
                'content' => 'Privater Kommentar',
            ]);
    }

    private function commentUrl(Project|Task $commentable): string
    {
        return '/api/comments?'.http_build_query([
            'commentable_type' => $commentable::class,
            'commentable_id' => $commentable->id,
        ]);
    }

    private function commentPayload(
        Project|Task $commentable,
        string $content = 'Neuer Kommentar'
    ): array {
        return [
            'commentable_type' => $commentable::class,
            'commentable_id' => $commentable->id,
            'content' => $content,
        ];
    }

    // Authentifizierung und Sichtbarkeit

    public function test_unauthenticated_user_cannot_access_comments(): void
    {
        $this->getJson($this->commentUrl($this->groupProject))
            ->assertUnauthorized();

        $this->postJson('/api/comments', $this->commentPayload(
            $this->groupProject
        ))->assertUnauthorized();

        $this->putJson("/api/comments/{$this->projectComment->id}", [
            'content' => 'Unerlaubte Änderung',
        ])->assertUnauthorized();

        $this->deleteJson("/api/comments/{$this->projectComment->id}")
            ->assertUnauthorized();
    }

    public function test_all_group_roles_can_read_project_comments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson($this->commentUrl($this->groupProject))
                ->assertOk()
                ->assertJsonCount(1)
                ->assertJsonPath('0.id', $this->projectComment->id);
        }
    }

    public function test_all_group_roles_can_read_task_comments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson($this->commentUrl($this->groupTask))
                ->assertOk()
                ->assertJsonCount(1)
                ->assertJsonPath('0.id', $this->taskComment->id);
        }
    }

    public function test_outsider_cannot_read_group_comments(): void
    {
        Sanctum::actingAs($this->outsider);

        foreach ([$this->groupProject, $this->groupTask] as $target) {
            $this->getJson($this->commentUrl($target))
                ->assertForbidden();
        }
    }

    public function test_personal_comments_are_private(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([$this->personalProject, $this->personalTask] as $target) {
            $this->getJson($this->commentUrl($target))
                ->assertForbidden();
        }
    }

    public function test_owner_can_read_personal_comments(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson($this->commentUrl($this->personalProject))
            ->assertOk()
            ->assertJsonPath('0.id', $this->personalComment->id);
    }

    public function test_shared_user_can_read_personal_comments(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson($this->commentUrl($this->personalProject))
            ->assertOk()
            ->assertJsonPath('0.id', $this->personalComment->id);
    }

    public function test_comments_are_filtered_by_type_and_id(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson($this->commentUrl($this->groupProject))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.content', 'Projektkommentar');

        $this->getJson($this->commentUrl($this->groupTask))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.content', 'Aufgabenkommentar');
    }

    // Kommentare erstellen

    public function test_all_group_roles_can_create_comments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            foreach ([$this->groupProject, $this->groupTask] as $target) {
                $this->postJson(
                    '/api/comments',
                    $this->commentPayload($target)
                )->assertCreated()
                    ->assertJsonPath('user_id', $user->id);

                $this->assertDatabaseHas('comments', [
                    'user_id' => $user->id,
                    'commentable_type' => $target::class,
                    'commentable_id' => $target->id,
                    'content' => 'Neuer Kommentar',
                ]);
            }
        }
    }

    public function test_outsider_cannot_create_group_comments(): void
    {
        Sanctum::actingAs($this->outsider);

        foreach ([$this->groupProject, $this->groupTask] as $target) {
            $this->postJson(
                '/api/comments',
                $this->commentPayload($target)
            )->assertForbidden();
        }

        $this->assertDatabaseMissing('comments', [
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_member_cannot_create_private_comments(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([$this->personalProject, $this->personalTask] as $target) {
            $this->postJson(
                '/api/comments',
                $this->commentPayload($target)
            )->assertForbidden();
        }

        $this->assertDatabaseMissing('comments', [
            'user_id' => $this->member->id,
            'commentable_type' => Project::class,
            'commentable_id' => $this->personalProject->id,
        ]);
    }

    public function test_owner_can_create_personal_comments(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson(
            '/api/comments',
            $this->commentPayload($this->personalProject)
        )->assertCreated();
    }

    public function test_shared_user_can_create_personal_comments(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->postJson(
            '/api/comments',
            $this->commentPayload($this->personalProject)
        )->assertCreated();
    }

    public function test_comment_author_cannot_be_forged(): void
    {
        Sanctum::actingAs($this->member);

        $payload = $this->commentPayload($this->groupProject);
        $payload['user_id'] = $this->admin->id;

        $this->postJson('/api/comments', $payload)
            ->assertCreated()
            ->assertJsonPath('user_id', $this->member->id);

        $this->assertDatabaseHas('comments', [
            'content' => 'Neuer Kommentar',
            'user_id' => $this->member->id,
        ]);
    }

    // Validierung der polymorphen Beziehungen

    public function test_short_commentable_types_are_supported(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([
            'project' => $this->groupProject,
            'task' => $this->groupTask,
        ] as $type => $target) {
            $this->getJson('/api/comments?'.http_build_query([
                'commentable_type' => $type,
                'commentable_id' => $target->id,
            ]))->assertOk();

            $this->postJson('/api/comments', [
                'commentable_type' => $type,
                'commentable_id' => $target->id,
                'content' => 'Kommentar mit Kurzform',
            ])->assertCreated()
                ->assertJsonPath('commentable_type', $target::class);
        }
    }

    public function test_unsupported_commentable_types_are_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        foreach ([
            'user',
            User::class,
            Group::class,
            Container::class,
            Comment::class,
            'Illuminate\\Support\\Facades\\DB',
            'invalid_model',
        ] as $type) {
            $this->getJson('/api/comments?'.http_build_query([
                'commentable_type' => $type,
                'commentable_id' => 1,
            ]))->assertUnprocessable()
                ->assertJsonValidationErrors('commentable_type');

            $this->postJson('/api/comments', [
                'commentable_type' => $type,
                'commentable_id' => 1,
                'content' => 'Ungültige Zuordnung',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('commentable_type');
        }

        $this->assertDatabaseMissing('comments', [
            'content' => 'Ungültige Zuordnung',
        ]);
    }

    public function test_nonexistent_commentable_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/comments?commentable_type=project&commentable_id=999999')
            ->assertNotFound();

        $this->postJson('/api/comments', [
            'commentable_type' => 'task',
            'commentable_id' => 999999,
            'content' => 'Verwaister Kommentar',
        ])->assertNotFound();

        $this->assertDatabaseMissing('comments', [
            'content' => 'Verwaister Kommentar',
        ]);
    }

    public function test_empty_comment_without_attachment_is_rejected(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([null, '', '   '] as $content) {
            $this->postJson('/api/comments', [
                'commentable_type' => 'project',
                'commentable_id' => $this->groupProject->id,
                'content' => $content,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('content');
        }

        $this->assertDatabaseCount('comments', 3);
    }

    // Kommentare bearbeiten

    public function test_author_can_update_own_comments(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([$this->projectComment, $this->taskComment] as $comment) {
            $this->putJson("/api/comments/{$comment->id}", [
                'content' => 'Bearbeiteter Kommentar',
            ])->assertOk()
                ->assertJsonPath('content', 'Bearbeiteter Kommentar');

            $this->assertDatabaseHas('comments', [
                'id' => $comment->id,
                'content' => 'Bearbeiteter Kommentar',
            ]);
        }
    }

    public function test_other_users_cannot_update_foreign_comments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->outsider,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/comments/{$this->projectComment->id}", [
                'content' => 'Unerlaubte Änderung',
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('comments', [
            'id' => $this->projectComment->id,
            'content' => 'Projektkommentar',
        ]);
    }

    public function test_comment_author_and_target_cannot_be_changed(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/comments/{$this->projectComment->id}", [
            'content' => 'Neuer Inhalt',
            'user_id' => $this->admin->id,
            'commentable_type' => Task::class,
            'commentable_id' => $this->personalTask->id,
        ])->assertOk();

        $this->assertDatabaseHas('comments', [
            'id' => $this->projectComment->id,
            'content' => 'Neuer Inhalt',
            'user_id' => $this->member->id,
            'commentable_type' => Project::class,
            'commentable_id' => $this->groupProject->id,
        ]);
    }

    // Kommentare löschen

    public function test_author_can_delete_own_comments(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([$this->projectComment, $this->taskComment] as $comment) {
            $this->deleteJson("/api/comments/{$comment->id}")
                ->assertOk();

            $this->assertDatabaseMissing('comments', [
                'id' => $comment->id,
            ]);
        }
    }

    public function test_other_users_cannot_delete_foreign_comments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->outsider,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson("/api/comments/{$this->projectComment->id}")
                ->assertForbidden();
        }

        $this->assertDatabaseHas('comments', [
            'id' => $this->projectComment->id,
        ]);
    }

    // Entzogene Projektberechtigungen

    public function test_former_group_member_loses_access_to_own_comments(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->groupProject->users()->attach($this->member->id);

        $this->groupTask->update([
            'assigned_user_id' => $this->member->id,
        ]);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        foreach ([$this->groupProject, $this->groupTask] as $target) {
            $this->getJson($this->commentUrl($target))
                ->assertForbidden();

            $this->postJson(
                '/api/comments',
                $this->commentPayload($target)
            )->assertForbidden();
        }

        foreach ([$this->projectComment, $this->taskComment] as $comment) {
            $this->putJson("/api/comments/{$comment->id}", [
                'content' => 'Unerlaubte Änderung',
            ])->assertForbidden();

            $this->deleteJson("/api/comments/{$comment->id}")
                ->assertForbidden();

            $this->assertDatabaseHas('comments', [
                'id' => $comment->id,
                'content' => $comment->content,
            ]);
        }
    }

    public function test_revoked_shared_user_cannot_modify_own_comment(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        $comment = $this->personalProject->comments()->create([
            'user_id' => $this->member->id,
            'content' => 'Gemeinsamer Kommentar',
        ]);

        $this->personalProject->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->putJson("/api/comments/{$comment->id}", [
            'content' => 'Unerlaubte Änderung',
        ])->assertForbidden();

        $this->deleteJson("/api/comments/{$comment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'content' => 'Gemeinsamer Kommentar',
        ]);
    }

    // Dateianhänge

    public function test_member_can_create_comment_with_attachment(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->post('/api/comments', [
            'commentable_type' => 'project',
            'commentable_id' => $this->groupProject->id,
            'content' => 'Kommentar mit Datei',
            'file' => UploadedFile::fake()->create(
                'test.pdf',
                100,
                'application/pdf'
            ),
        ], [
            'Accept' => 'application/json',
        ])->assertCreated();

        $attachment = Attachment::findOrFail(
            $response->json('attachments.0.id')
        );

        $this->assertDatabaseHas('attachments', [
            'id' => $attachment->id,
            'comment_id' => $response->json('id'),
            'project_id' => $this->groupProject->id,
            'task_id' => null,
            'user_id' => $this->member->id,
            'file_name' => 'test.pdf',
        ]);

        Storage::disk(config('attachments.disk'))->assertExists(
            $attachment->file_path
        );
    }

    public function test_attachment_only_comment_is_allowed(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->post('/api/comments', [
            'commentable_type' => 'task',
            'commentable_id' => $this->groupTask->id,
            'file' => UploadedFile::fake()->create(
                'test.pdf',
                100,
                'application/pdf'
            ),
        ], [
            'Accept' => 'application/json',
        ])->assertCreated()
            ->assertJsonPath('content', '');

        $attachment = Attachment::findOrFail(
            $response->json('attachments.0.id')
        );

        $this->assertDatabaseHas('attachments', [
            'id' => $attachment->id,
            'comment_id' => $response->json('id'),
            'task_id' => $this->groupTask->id,
            'project_id' => null,
        ]);

        Storage::disk(config('attachments.disk'))->assertExists(
            $attachment->file_path
        );
    }

    public function test_outsider_cannot_upload_comment_attachment(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->post('/api/comments', [
            'commentable_type' => 'project',
            'commentable_id' => $this->groupProject->id,
            'content' => 'Unerlaubter Upload',
            'file' => UploadedFile::fake()->create('test.pdf', 100),
        ], [
            'Accept' => 'application/json',
        ])->assertForbidden();

        $this->assertDatabaseCount('attachments', 0);

        $this->assertDatabaseMissing('comments', [
            'content' => 'Unerlaubter Upload',
        ]);

        $this->assertSame(
            [],
            Storage::disk(config('attachments.disk'))->allFiles()
        );
    }

    public function test_oversized_comment_attachment_is_rejected(): void
    {
        Sanctum::actingAs($this->member);

        $this->post('/api/comments', [
            'commentable_type' => 'project',
            'commentable_id' => $this->groupProject->id,
            'content' => 'Zu große Datei',
            'file' => UploadedFile::fake()->create(
                'large.pdf',
                config('attachments.max_size_kb') + 1
            ),
        ], [
            'Accept' => 'application/json',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('attachments', 0);

        $this->assertDatabaseMissing('comments', [
            'content' => 'Zu große Datei',
        ]);

        $this->assertSame(
            [],
            Storage::disk(config('attachments.disk'))->allFiles()
        );
    }

    public function test_deleting_own_comment_removes_attachment(): void
    {
        Sanctum::actingAs($this->member);

        $path = 'comment-attachments/test.pdf';

        Storage::disk(config('attachments.disk'))->put($path, 'Testinhalt');

        $attachment = Attachment::create([
            'user_id' => $this->member->id,
            'comment_id' => $this->projectComment->id,
            'project_id' => $this->groupProject->id,
            'task_id' => null,
            'file_path' => $path,
            'file_name' => 'test.pdf',
        ]);

        $this->deleteJson("/api/comments/{$this->projectComment->id}")
            ->assertOk();

        $this->assertDatabaseMissing('comments', [
            'id' => $this->projectComment->id,
        ]);

        $this->assertDatabaseMissing('attachments', [
            'id' => $attachment->id,
        ]);

        Storage::disk(config('attachments.disk'))->assertMissing($path);
    }

    public function test_unauthorized_comment_deletion_preserves_attachment(): void
    {
        $path = 'comment-attachments/test.pdf';

        Storage::disk(config('attachments.disk'))->put($path, 'Testinhalt');

        $attachment = Attachment::create([
            'user_id' => $this->member->id,
            'comment_id' => $this->projectComment->id,
            'project_id' => $this->groupProject->id,
            'task_id' => null,
            'file_path' => $path,
            'file_name' => 'test.pdf',
        ]);

        Sanctum::actingAs($this->outsider);

        $this->deleteJson("/api/comments/{$this->projectComment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', [
            'id' => $this->projectComment->id,
        ]);

        $this->assertDatabaseHas('attachments', [
            'id' => $attachment->id,
        ]);

        Storage::disk(config('attachments.disk'))->assertExists($path);
    }
}
