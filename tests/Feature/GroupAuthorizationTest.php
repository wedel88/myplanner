<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GroupAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $productOwner;

    private User $member;

    private User $outsider;

    private Group $group;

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
    }

    public function test_unauthenticated_user_cannot_access_groups(): void
    {
        $this->getJson('/api/groups')
            ->assertUnauthorized();
    }

    public function test_user_can_create_group_and_becomes_admin(): void
    {
        Sanctum::actingAs($this->outsider);

        $response = $this->postJson('/api/groups', [
            'name' => 'Neue Gruppe',
        ])->assertCreated();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $response->json('data.id'),
            'user_id' => $this->outsider->id,
            'role' => 'admin',
        ]);
    }

    public function test_member_can_view_group(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/groups/{$this->group->id}")
            ->assertOk();

        $this->getJson("/api/groups/{$this->group->id}/members")
            ->assertOk();
    }

    public function test_outsider_cannot_view_group(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/groups/{$this->group->id}")
            ->assertForbidden();

        $this->getJson("/api/groups/{$this->group->id}/members")
            ->assertForbidden();

        $this->getJson('/api/groups')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_admin_can_update_group(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/groups/{$this->group->id}", [
            'name' => 'Aktualisierte Gruppe',
        ])->assertOk();

        $this->assertDatabaseHas('groups', [
            'id' => $this->group->id,
            'name' => 'Aktualisierte Gruppe',
        ]);
    }

    public function test_non_admins_cannot_update_or_delete_group(): void
    {
        foreach ([
            $this->productOwner,
            $this->member,
            $this->outsider,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/groups/{$this->group->id}", [
                'name' => 'Unerlaubte Änderung',
            ])->assertForbidden();

            $this->deleteJson("/api/groups/{$this->group->id}")
                ->assertForbidden();
        }

        $this->assertDatabaseHas('groups', [
            'id' => $this->group->id,
            'name' => 'Testgruppe',
        ]);
    }

    public function test_admin_can_add_member_with_elevated_role(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/groups/{$this->group->id}/members", [
            'email' => $this->outsider->email,
            'role' => 'product_owner',
        ])->assertOk();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->outsider->id,
            'role' => 'product_owner',
        ]);
    }

    public function test_product_owner_can_add_regular_member(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->postJson("/api/groups/{$this->group->id}/members", [
            'email' => $this->outsider->email,
            'role' => 'member',
        ])->assertOk();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->outsider->id,
            'role' => 'member',
        ]);
    }

    public function test_product_owner_cannot_add_privileged_members(): void
    {
        Sanctum::actingAs($this->productOwner);

        foreach (['admin', 'product_owner'] as $role) {
            $this->postJson("/api/groups/{$this->group->id}/members", [
                'email' => $this->outsider->email,
                'role' => $role,
            ])->assertForbidden();
        }

        $this->assertDatabaseMissing('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_member_cannot_add_other_users(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson("/api/groups/{$this->group->id}/members", [
            'email' => $this->outsider->email,
            'role' => 'member',
        ])->assertForbidden();

        $this->assertDatabaseMissing('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_outsider_cannot_join_group_as_admin(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->postJson("/api/groups/{$this->group->id}/members", [
            'email' => $this->outsider->email,
            'role' => 'admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->outsider->id,
        ]);
    }

    public function test_non_admins_cannot_promote_themselves(): void
    {
        foreach ([
            $this->productOwner,
            $this->member,
            $this->outsider,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->putJson(
                "/api/groups/{$this->group->id}/members/{$user->id}",
                ['role' => 'admin']
            )->assertForbidden();
        }

        $this->assertSame(
            1,
            $this->group->users()
                ->wherePivot('role', 'admin')
                ->count()
        );
    }

    public function test_admin_can_change_member_role(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson(
            "/api/groups/{$this->group->id}/members/{$this->member->id}",
            ['role' => 'product_owner']
        )->assertOk();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->member->id,
            'role' => 'product_owner',
        ]);
    }

    public function test_last_admin_cannot_be_demoted(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson(
            "/api/groups/{$this->group->id}/members/{$this->admin->id}",
            ['role' => 'member']
        )->assertUnprocessable();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->admin->id,
            'role' => 'admin',
        ]);
    }

    public function test_last_admin_cannot_be_removed(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/groups/{$this->group->id}/members/{$this->admin->id}"
        )->assertUnprocessable();

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->admin->id,
            'role' => 'admin',
        ]);
    }

    public function test_non_admins_cannot_remove_members(): void
    {
        foreach ([
            $this->productOwner,
            $this->member,
            $this->outsider,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson(
                "/api/groups/{$this->group->id}/members/{$this->admin->id}"
            )->assertForbidden();
        }

        $this->assertDatabaseHas('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->admin->id,
            'role' => 'admin',
        ]);
    }

    public function test_admin_can_remove_regular_member(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/groups/{$this->group->id}/members/{$this->member->id}"
        )->assertOk();

        $this->assertDatabaseMissing('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->member->id,
        ]);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/groups/{$this->group->id}")
            ->assertForbidden();
    }

    public function test_admin_can_leave_when_another_admin_exists(): void
    {
        $this->group->users()->updateExistingPivot(
            $this->productOwner->id,
            ['role' => 'admin']
        );

        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/groups/{$this->group->id}/members/{$this->admin->id}"
        )->assertOk();

        $this->assertDatabaseMissing('group_user', [
            'group_id' => $this->group->id,
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_admin_can_delete_empty_group(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/groups/{$this->group->id}")
            ->assertOk();

        $this->assertDatabaseMissing('groups', [
            'id' => $this->group->id,
        ]);
    }

    public function test_admin_cannot_delete_group_with_projects(): void
    {
        $this->createProject($this->admin, $this->group);

        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/groups/{$this->group->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('groups', [
            'id' => $this->group->id,
        ]);
    }

    public function test_admin_and_product_owner_can_assign_own_projects(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            $project = $this->createProject($user);

            Sanctum::actingAs($user);

            $this->postJson(
                "/api/groups/{$this->group->id}/projects/assign",
                ['project_id' => $project->id]
            )->assertOk();

            $this->assertDatabaseHas('projects', [
                'id' => $project->id,
                'group_id' => $this->group->id,
            ]);
        }
    }

    public function test_member_cannot_assign_own_project_to_group(): void
    {
        $project = $this->createProject($this->member);

        Sanctum::actingAs($this->member);

        $this->postJson(
            "/api/groups/{$this->group->id}/projects/assign",
            ['project_id' => $project->id]
        )->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'group_id' => null,
        ]);
    }

    public function test_admin_cannot_assign_foreign_shared_project(): void
    {
        $project = $this->createProject($this->outsider);
        $project->users()->attach($this->admin->id);

        Sanctum::actingAs($this->admin);

        $this->postJson(
            "/api/groups/{$this->group->id}/projects/assign",
            ['project_id' => $project->id]
        )->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'group_id' => null,
        ]);
    }

    public function test_project_cannot_be_transferred_from_another_group(): void
    {
        $otherGroup = Group::create([
            'name' => 'Andere Gruppe',
            'created_by_user_id' => $this->admin->id,
        ]);

        $otherGroup->users()->attach($this->admin->id, [
            'role' => 'admin',
        ]);

        $project = $this->createProject($this->admin, $otherGroup);

        Sanctum::actingAs($this->admin);

        $this->postJson(
            "/api/groups/{$this->group->id}/projects/assign",
            ['project_id' => $project->id]
        )->assertUnprocessable();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'group_id' => $otherGroup->id,
        ]);
    }

    public function test_admin_can_remove_own_project_from_group(): void
    {
        $project = $this->createProject($this->admin, $this->group);

        Sanctum::actingAs($this->admin);

        $this->deleteJson(
            "/api/groups/{$this->group->id}/projects/{$project->id}"
        )->assertOk();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'group_id' => null,
        ]);
    }

    public function test_product_owner_cannot_remove_foreign_project(): void
    {
        $project = $this->createProject($this->admin, $this->group);

        Sanctum::actingAs($this->productOwner);

        $this->deleteJson(
            "/api/groups/{$this->group->id}/projects/{$project->id}"
        )->assertForbidden();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'group_id' => $this->group->id,
        ]);
    }

    private function createProject(
        User $owner,
        ?Group $group = null
    ): Project {
        return Project::create([
            'name' => 'Testprojekt',
            'user_id' => $owner->id,
            'group_id' => $group?->id,
        ]);
    }
}
