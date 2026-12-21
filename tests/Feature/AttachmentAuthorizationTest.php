<?php

namespace Tests\Feature;

use App\Models\Attachment;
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

class AttachmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $productOwner;

    private User $member;

    private User $outsider;

    private Group $group;

    private Project $project;

    private Project $personalProject;

    private Task $task;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = config('attachments.disk');

        Storage::fake($this->disk);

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

        $this->project = Project::create([
            'name' => 'Gruppenprojekt',
            'user_id' => $this->admin->id,
            'group_id' => $this->group->id,
        ]);

        $this->personalProject = Project::create([
            'name' => 'Persönliches Projekt',
            'user_id' => $this->admin->id,
        ]);

        $container = Container::create([
            'project_id' => $this->project->id,
            'name' => 'Aufgaben',
            'position' => 0,
        ]);

        $this->task = Task::create([
            'container_id' => $container->id,
            'title' => 'Testaufgabe',
            'status' => 'open',
            'position' => 0,
        ]);
    }

    private function createAttachment(
        User $user,
        array $attributes = []
    ): Attachment {
        $path = 'test-attachments/'.fake()->uuid().'.pdf';

        Storage::disk($this->disk)->put(
            $path,
            'Test attachment content'
        );

        return Attachment::create(array_merge([
            'user_id' => $user->id,
            'project_id' => $this->project->id,
            'file_path' => $path,
            'file_name' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 23,
        ], $attributes));
    }

    // ==================================================
    // Authentication
    // ==================================================

    public function test_guest_cannot_upload_attachment(): void
    {
        $this->postJson(
            "/api/projects/{$this->project->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'test.pdf',
                    100,
                    'application/pdf'
                ),
            ]
        )->assertUnauthorized();

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_guest_cannot_download_attachment(): void
    {
        $attachment = $this->createAttachment($this->admin);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertUnauthorized();
    }

    public function test_guest_cannot_delete_attachment(): void
    {
        $attachment = $this->createAttachment($this->admin);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertUnauthorized();

        $this->assertModelExists($attachment);

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    // ==================================================
    // Project attachment uploads
    // ==================================================

    public function test_group_members_can_upload_project_attachments(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $response = $this->post(
                "/api/projects/{$this->project->id}/attachments",
                [
                    'file' => UploadedFile::fake()->create(
                        'project.pdf',
                        100,
                        'application/pdf'
                    ),
                ],
                ['Accept' => 'application/json']
            );

            $response->assertCreated();

            $attachment = Attachment::findOrFail(
                $response->json('id')
            );

            $this->assertEquals(
                $user->id,
                $attachment->user_id
            );

            $this->assertEquals(
                $this->project->id,
                $attachment->project_id
            );

            $this->assertEquals(
                'application/pdf',
                $attachment->mime_type
            );

            $this->assertGreaterThan(
                0,
                $attachment->file_size
            );

            Storage::disk($this->disk)
                ->assertExists($attachment->file_path);
        }

        $this->assertDatabaseCount('attachments', 3);
    }

    public function test_outsider_cannot_upload_project_attachment(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->post(
            "/api/projects/{$this->project->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'test.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )->assertForbidden();

        $this->assertDatabaseCount('attachments', 0);

        $this->assertEmpty(
            Storage::disk($this->disk)->allFiles()
        );
    }

    public function test_personal_project_owner_can_upload_attachment(): void
    {
        Sanctum::actingAs($this->admin);

        $this->post(
            "/api/projects/{$this->personalProject->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'personal.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )->assertCreated();

        $this->assertDatabaseHas('attachments', [
            'project_id' => $this->personalProject->id,
            'user_id' => $this->admin->id,
            'file_name' => 'personal.pdf',
        ]);
    }

    public function test_unshared_personal_project_rejects_upload(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->post(
            "/api/projects/{$this->personalProject->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'test.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )->assertForbidden();

        $this->assertDatabaseCount('attachments', 0);
    }

    // ==================================================
    // Task attachment uploads
    // ==================================================

    public function test_member_can_upload_task_attachment(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->post(
            "/api/tasks/{$this->task->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'task.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();

        $attachment = Attachment::findOrFail(
            $response->json('id')
        );

        $this->assertEquals(
            $this->task->id,
            $attachment->task_id
        );

        $this->assertEquals(
            $this->member->id,
            $attachment->user_id
        );

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    public function test_outsider_cannot_upload_task_attachment(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->post(
            "/api/tasks/{$this->task->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'test.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )->assertForbidden();

        $this->assertDatabaseCount('attachments', 0);
    }

    // ==================================================
    // Attachment downloads
    // ==================================================

    public function test_group_members_can_download_project_attachment(): void
    {
        $attachment = $this->createAttachment($this->admin);

        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->get(
                "/api/attachments/{$attachment->id}/download"
            )
                ->assertOk()
                ->assertDownload('test.pdf')
                ->assertHeader(
                    'Content-Type',
                    'application/octet-stream'
                )
                ->assertHeader(
                    'X-Content-Type-Options',
                    'nosniff'
                );
        }
    }

    public function test_outsider_cannot_download_project_attachment(): void
    {
        $attachment = $this->createAttachment($this->admin);

        Sanctum::actingAs($this->outsider);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    public function test_member_can_download_task_attachment(): void
    {
        $attachment = $this->createAttachment(
            $this->admin,
            [
                'project_id' => null,
                'task_id' => $this->task->id,
            ]
        );

        Sanctum::actingAs($this->member);

        $this->get(
            "/api/attachments/{$attachment->id}/download"
        )
            ->assertOk()
            ->assertDownload('test.pdf');
    }

    public function test_outsider_cannot_download_task_attachment(): void
    {
        $attachment = $this->createAttachment(
            $this->admin,
            [
                'project_id' => null,
                'task_id' => $this->task->id,
            ]
        );

        Sanctum::actingAs($this->outsider);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    public function test_personal_project_owner_can_download_attachment(): void
    {
        $attachment = $this->createAttachment(
            $this->admin,
            ['project_id' => $this->personalProject->id]
        );

        Sanctum::actingAs($this->admin);

        $this->get(
            "/api/attachments/{$attachment->id}/download"
        )->assertOk();
    }

    public function test_outsider_cannot_download_personal_attachment(): void
    {
        $attachment = $this->createAttachment(
            $this->admin,
            ['project_id' => $this->personalProject->id]
        );

        Sanctum::actingAs($this->outsider);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    public function test_shared_project_member_can_download_attachment(): void
    {
        $this->personalProject->users()->attach(
            $this->outsider->id
        );

        $attachment = $this->createAttachment(
            $this->admin,
            ['project_id' => $this->personalProject->id]
        );

        Sanctum::actingAs($this->outsider);

        $this->get(
            "/api/attachments/{$attachment->id}/download"
        )->assertOk();
    }

    public function test_missing_attachment_file_returns_not_found(): void
    {
        $attachment = $this->createAttachment($this->admin);

        Storage::disk($this->disk)->delete(
            $attachment->file_path
        );

        Sanctum::actingAs($this->admin);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertNotFound();
    }

    // ==================================================
    // Attachment deletion
    // ==================================================

    public function test_member_can_delete_own_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        Sanctum::actingAs($this->member);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertOk();

        $this->assertModelMissing($attachment);

        Storage::disk($this->disk)
            ->assertMissing($attachment->file_path);
    }

    public function test_member_cannot_delete_another_users_attachment(): void
    {
        $attachment = $this->createAttachment($this->admin);

        Sanctum::actingAs($this->member);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertForbidden();

        $this->assertModelExists($attachment);

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    public function test_admin_can_delete_member_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertOk();

        $this->assertModelMissing($attachment);

        Storage::disk($this->disk)
            ->assertMissing($attachment->file_path);
    }

    public function test_product_owner_can_delete_member_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        Sanctum::actingAs($this->productOwner);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertOk();

        $this->assertModelMissing($attachment);

        Storage::disk($this->disk)
            ->assertMissing($attachment->file_path);
    }

    public function test_outsider_cannot_delete_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        Sanctum::actingAs($this->outsider);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertForbidden();

        $this->assertModelExists($attachment);

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    public function test_member_can_delete_own_task_attachment(): void
    {
        $attachment = $this->createAttachment(
            $this->member,
            [
                'project_id' => null,
                'task_id' => $this->task->id,
            ]
        );

        Sanctum::actingAs($this->member);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertOk();

        $this->assertModelMissing($attachment);

        Storage::disk($this->disk)
            ->assertMissing($attachment->file_path);
    }

    // ==================================================
    // Revoked access
    // ==================================================

    public function test_former_group_member_cannot_download_own_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    public function test_former_group_member_cannot_delete_own_attachment(): void
    {
        $attachment = $this->createAttachment($this->member);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertForbidden();

        $this->assertModelExists($attachment);

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    public function test_revoked_shared_access_prevents_download(): void
    {
        $this->personalProject->users()->attach(
            $this->outsider->id
        );

        $attachment = $this->createAttachment(
            $this->outsider,
            ['project_id' => $this->personalProject->id]
        );

        $this->personalProject->users()->detach(
            $this->outsider->id
        );

        Sanctum::actingAs($this->outsider);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    // ==================================================
    // Comment attachments
    // ==================================================

    public function test_group_member_can_download_comment_attachment(): void
    {
        $comment = $this->project->comments()->create([
            'user_id' => $this->admin->id,
            'content' => 'Testkommentar',
        ]);

        $attachment = $this->createAttachment(
            $this->admin,
            ['comment_id' => $comment->id]
        );

        Sanctum::actingAs($this->member);

        $this->get(
            "/api/attachments/{$attachment->id}/download"
        )->assertOk();
    }

    public function test_outsider_cannot_download_comment_attachment(): void
    {
        $comment = $this->project->comments()->create([
            'user_id' => $this->admin->id,
            'content' => 'Testkommentar',
        ]);

        $attachment = $this->createAttachment(
            $this->admin,
            ['comment_id' => $comment->id]
        );

        Sanctum::actingAs($this->outsider);

        $this->getJson(
            "/api/attachments/{$attachment->id}/download"
        )->assertForbidden();
    }

    public function test_comment_author_can_delete_comment_attachment(): void
    {
        $comment = $this->project->comments()->create([
            'user_id' => $this->member->id,
            'content' => 'Testkommentar',
        ]);

        $attachment = $this->createAttachment(
            $this->member,
            ['comment_id' => $comment->id]
        );

        Sanctum::actingAs($this->member);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertOk();

        $this->assertModelMissing($attachment);
        $this->assertModelExists($comment);

        Storage::disk($this->disk)
            ->assertMissing($attachment->file_path);
    }

    public function test_admin_cannot_delete_another_users_comment_attachment(): void
    {
        $comment = $this->project->comments()->create([
            'user_id' => $this->member->id,
            'content' => 'Testkommentar',
        ]);

        $attachment = $this->createAttachment(
            $this->member,
            ['comment_id' => $comment->id]
        );

        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/attachments/{$attachment->id}"
        )->assertForbidden();

        $this->assertModelExists($attachment);

        Storage::disk($this->disk)
            ->assertExists($attachment->file_path);
    }

    // ==================================================
    // Upload validation
    // ==================================================

    public function test_oversized_attachment_is_rejected(): void
    {
        Sanctum::actingAs($this->member);

        $this->post(
            "/api/projects/{$this->project->id}/attachments",
            [
                'file' => UploadedFile::fake()->create(
                    'large.pdf',
                    config('attachments.max_size_kb') + 1,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('attachments', 0);

        $this->assertEmpty(
            Storage::disk($this->disk)->allFiles()
        );
    }

    public function test_upload_requires_file(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson(
            "/api/projects/{$this->project->id}/attachments",
            []
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('attachments', 0);
    }

    public function test_upload_cannot_forge_user_id(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->post(
            "/api/projects/{$this->project->id}/attachments",
            [
                'user_id' => $this->admin->id,
                'file' => UploadedFile::fake()->create(
                    'test.pdf',
                    100,
                    'application/pdf'
                ),
            ],
            ['Accept' => 'application/json']
        );

        $response->assertCreated();

        $attachment = Attachment::findOrFail(
            $response->json('id')
        );

        $this->assertEquals(
            $this->member->id,
            $attachment->user_id
        );
    }
}
