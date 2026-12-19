<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $productOwner;

    private User $member;

    private User $outsider;

    private Group $group;

    private Project $groupProject;

    private Project $personalProject;

    protected function setUp(): void
    {
        parent::setUp();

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
    }

    // Authentifizierung

    public function test_unauthenticated_user_cannot_access_projects(): void
    {
        $this->getJson('/api/projects')
            ->assertUnauthorized();

        $this->getJson("/api/projects/{$this->groupProject->id}")
            ->assertUnauthorized();
    }

    // Projektzugriff

    public function test_group_members_can_view_group_project(): void
    {
        foreach ([$this->admin, $this->productOwner, $this->member] as $user) {
            Sanctum::actingAs($user);

            $this->getJson("/api/projects/{$this->groupProject->id}")
                ->assertOk()
                ->assertJsonPath('id', $this->groupProject->id);
        }
    }

    public function test_outsider_cannot_view_group_project(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/projects/{$this->groupProject->id}")
            ->assertForbidden();
    }

    public function test_personal_project_is_private(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/projects/{$this->personalProject->id}")
            ->assertForbidden();
    }

    public function test_owner_can_view_personal_project(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/projects/{$this->personalProject->id}")
            ->assertOk();
    }

    public function test_shared_user_can_view_personal_project(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/projects/{$this->personalProject->id}")
            ->assertOk();

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $this->personalProject->id,
                'name' => $this->personalProject->name,
            ]);
    }

    public function test_former_group_member_loses_access_even_as_project_owner(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->groupProject->users()->attach($this->member->id);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/projects/{$this->groupProject->id}")
            ->assertForbidden();

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_project_membership_does_not_override_group_membership(): void
    {
        $this->groupProject->users()->attach($this->outsider->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/projects/{$this->groupProject->id}")
            ->assertForbidden();

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_project_index_only_returns_accessible_projects(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupProject->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(0);
    }

    // Projekte erstellen

    public function test_every_user_can_create_personal_project(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->postJson('/api/projects', [
            'name' => 'Neues persönliches Projekt',
        ])->assertCreated();

        $this->assertDatabaseHas('projects', [
            'name' => 'Neues persönliches Projekt',
            'user_id' => $this->outsider->id,
            'group_id' => null,
        ]);
    }

    public function test_admin_and_product_owner_can_create_group_projects(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/projects', [
                'name' => 'Neues Gruppenprojekt',
                'group_id' => $this->group->id,
            ])->assertCreated();

            $this->assertDatabaseHas('projects', [
                'name' => 'Neues Gruppenprojekt',
                'user_id' => $user->id,
                'group_id' => $this->group->id,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_create_group_projects(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/projects', [
                'name' => 'Unerlaubtes Projekt',
                'group_id' => $this->group->id,
            ])->assertForbidden();
        }

        $this->assertDatabaseMissing('projects', [
            'name' => 'Unerlaubtes Projekt',
        ]);
    }

    // Projekte bearbeiten

    public function test_admin_and_product_owner_can_update_group_project(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $name = 'Projekt aktualisiert '.$user->id;

            $this->putJson("/api/projects/{$this->groupProject->id}", [
                'name' => $name,
            ])->assertOk();

            $this->assertDatabaseHas('projects', [
                'id' => $this->groupProject->id,
                'name' => $name,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_update_group_project(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/projects/{$this->groupProject->id}", [
                'name' => 'Unerlaubte Änderung',
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'name' => 'Gruppenprojekt',
        ]);
    }

    public function test_shared_user_cannot_manage_personal_project(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->putJson("/api/projects/{$this->personalProject->id}", [
            'name' => 'Unerlaubte Änderung',
        ])->assertForbidden();

        $this->deleteJson("/api/projects/{$this->personalProject->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $this->personalProject->id,
            'name' => 'Persönliches Projekt',
        ]);
    }

    public function test_group_assignment_cannot_be_changed_through_project_update(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/projects/{$this->groupProject->id}", [
            'group_id' => null,
        ])->assertUnprocessable();

        $this->putJson("/api/projects/{$this->personalProject->id}", [
            'group_id' => $this->group->id,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'group_id' => $this->group->id,
        ]);

        $this->assertDatabaseHas('projects', [
            'id' => $this->personalProject->id,
            'group_id' => null,
        ]);
    }

    // Projekte löschen

    public function test_member_and_outsider_cannot_delete_group_project(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson("/api/projects/{$this->groupProject->id}")
                ->assertForbidden();

            $this->assertDatabaseHas('projects', [
                'id' => $this->groupProject->id,
            ]);
        }
    }

    public function test_admin_can_delete_group_project(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/projects/{$this->groupProject->id}")
            ->assertOk();

        $this->assertDatabaseMissing('projects', [
            'id' => $this->groupProject->id,
        ]);
    }

    public function test_product_owner_can_delete_group_project(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->deleteJson("/api/projects/{$this->groupProject->id}")
            ->assertOk();

        $this->assertDatabaseMissing('projects', [
            'id' => $this->groupProject->id,
        ]);
    }

    // Archivierung

    public function test_member_and_outsider_cannot_archive_group_project(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->postJson("/api/projects/{$this->groupProject->id}/archive")
                ->assertForbidden();
        }

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'is_archived' => false,
        ]);
    }

    public function test_product_owner_can_archive_group_project(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->postJson("/api/projects/{$this->groupProject->id}/archive")
            ->assertOk();

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'is_archived' => true,
        ]);
    }

    public function test_archived_projects_are_filtered_by_access(): void
    {
        $this->groupProject->update(['is_archived' => true]);
        $this->personalProject->update(['is_archived' => true]);

        Sanctum::actingAs($this->member);

        $this->getJson('/api/projects/archived/list')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupProject->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/projects/archived/list')
            ->assertOk()
            ->assertJsonCount(0);
    }

    // Projektsortierung

    public function test_authorized_user_can_reorder_projects(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/projects/reorder', [
            'project_ids' => [
                $this->personalProject->id,
                $this->groupProject->id,
            ],
        ])->assertOk();

        $this->assertDatabaseHas('projects', [
            'id' => $this->personalProject->id,
            'sort_order' => 0,
        ]);

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'sort_order' => 1,
        ]);
    }

    public function test_member_cannot_reorder_group_projects(): void
    {
        $this->groupProject->update(['sort_order' => 5]);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/projects/reorder', [
            'project_ids' => [$this->groupProject->id],
        ])->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'sort_order' => 5,
        ]);
    }

    public function test_reorder_does_not_partially_update_projects(): void
    {
        $ownProject = Project::create([
            'name' => 'Eigenes Projekt',
            'user_id' => $this->member->id,
            'sort_order' => 7,
        ]);

        $this->groupProject->update(['sort_order' => 9]);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/projects/reorder', [
            'project_ids' => [
                $ownProject->id,
                $this->groupProject->id,
            ],
        ])->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $ownProject->id,
            'sort_order' => 7,
        ]);

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'sort_order' => 9,
        ]);
    }

    // Projektmitglieder

    public function test_owner_can_share_personal_project(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/projects/{$this->personalProject->id}/members", [
            'email' => $this->member->email,
        ])->assertOk();

        $this->assertDatabaseHas('project_user', [
            'project_id' => $this->personalProject->id,
            'user_id' => $this->member->id,
        ]);
    }

    public function test_shared_user_cannot_invite_other_users(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->postJson("/api/projects/{$this->personalProject->id}/members", [
            'email' => $this->outsider->email,
        ])->assertForbidden();

        $this->assertDatabaseMissing('project_user', [
            'project_id' => $this->personalProject->id,
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_group_project_cannot_be_shared_directly(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/projects/{$this->groupProject->id}/members", [
            'email' => $this->outsider->email,
        ])->assertForbidden();

        $this->assertDatabaseMissing('project_user', [
            'project_id' => $this->groupProject->id,
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_assignable_group_users_exclude_former_members(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->admin);

        $this->getJson("/api/projects/{$this->groupProject->id}/users")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonMissing([
                'email' => $this->member->email,
            ]);
    }

    // Untergeordnete Projektressourcen

    public function test_member_can_view_project_resources(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/projects/{$this->groupProject->id}/containers")
            ->assertOk();

        $this->getJson("/api/projects/{$this->groupProject->id}/users")
            ->assertOk();

        $this->getJson("/api/projects/{$this->groupProject->id}/files")
            ->assertOk();
    }

    public function test_outsider_cannot_view_project_resources(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/projects/{$this->groupProject->id}/containers")
            ->assertForbidden();

        $this->getJson("/api/projects/{$this->groupProject->id}/users")
            ->assertForbidden();

        $this->getJson("/api/projects/{$this->groupProject->id}/files")
            ->assertForbidden();
    }

    // Projektvorlagen

    public function test_templates_are_filtered_by_access(): void
    {
        $this->groupProject->update(['is_template' => true]);
        $this->personalProject->update(['is_template' => true]);

        Sanctum::actingAs($this->member);

        $this->getJson('/api/templates')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupProject->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/templates')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_member_and_outsider_cannot_mark_project_as_template(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->postJson("/api/projects/{$this->groupProject->id}/mark-template")
                ->assertForbidden();
        }

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'is_template' => false,
        ]);
    }

    public function test_product_owner_can_mark_project_as_template(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->postJson("/api/projects/{$this->groupProject->id}/mark-template")
            ->assertOk();

        $this->assertDatabaseHas('projects', [
            'id' => $this->groupProject->id,
            'is_template' => true,
        ]);
    }

    public function test_outsider_cannot_copy_foreign_template(): void
    {
        $this->groupProject->update(['is_template' => true]);

        Sanctum::actingAs($this->outsider);

        $this->postJson('/api/projects/from-template', [
            'template_id' => $this->groupProject->id,
            'name' => 'Unerlaubte Kopie',
        ])->assertForbidden();

        $this->assertDatabaseMissing('projects', [
            'name' => 'Unerlaubte Kopie',
        ]);
    }

    public function test_regular_project_cannot_be_used_as_template(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/projects/from-template', [
            'template_id' => $this->personalProject->id,
            'name' => 'Ungültige Kopie',
        ])->assertForbidden();

        $this->assertDatabaseMissing('projects', [
            'name' => 'Ungültige Kopie',
        ]);
    }

    public function test_member_can_create_personal_project_from_accessible_template(): void
    {
        $this->groupProject->update(['is_template' => true]);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/projects/from-template', [
            'template_id' => $this->groupProject->id,
            'name' => 'Projekt aus Vorlage',
        ])->assertCreated();

        $this->assertDatabaseHas('projects', [
            'name' => 'Projekt aus Vorlage',
            'user_id' => $this->member->id,
            'group_id' => null,
            'is_template' => false,
        ]);
    }
}
