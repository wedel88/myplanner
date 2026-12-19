<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContainerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $productOwner;

    private User $member;

    private User $outsider;

    private Group $group;

    private Project $groupProject;

    private Project $personalProject;

    private Container $groupContainer;

    private Container $personalContainer;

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

        $this->groupContainer = Container::create([
            'project_id' => $this->groupProject->id,
            'name' => 'In Bearbeitung',
            'position' => 0,
            'force_status' => null,
        ]);

        $this->personalContainer = Container::create([
            'project_id' => $this->personalProject->id,
            'name' => 'Persönliche Aufgaben',
            'position' => 0,
            'force_status' => null,
        ]);
    }

    // Authentifizierung

    public function test_unauthenticated_user_cannot_access_containers(): void
    {
        $this->getJson('/api/containers')
            ->assertUnauthorized();

        $this->getJson("/api/containers/{$this->groupContainer->id}")
            ->assertUnauthorized();
    }

    // Container anzeigen

    public function test_group_members_can_view_group_container(): void
    {
        foreach ([$this->admin, $this->productOwner, $this->member] as $user) {
            Sanctum::actingAs($user);

            $this->getJson("/api/containers/{$this->groupContainer->id}")
                ->assertOk()
                ->assertJsonPath('id', $this->groupContainer->id);
        }
    }

    public function test_outsider_cannot_view_group_container(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/containers/{$this->groupContainer->id}")
            ->assertForbidden();
    }

    public function test_personal_container_is_private(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/containers/{$this->personalContainer->id}")
            ->assertForbidden();
    }

    public function test_owner_can_view_personal_container(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/containers/{$this->personalContainer->id}")
            ->assertOk();
    }

    public function test_shared_user_can_view_personal_container(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/containers/{$this->personalContainer->id}")
            ->assertOk();
    }

    public function test_former_group_member_loses_container_access(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->groupProject->users()->attach($this->member->id);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/containers/{$this->groupContainer->id}")
            ->assertForbidden();

        $this->getJson('/api/containers')
            ->assertOk()
            ->assertJsonCount(0);
    }

    // Containerlisten

    public function test_container_index_only_returns_accessible_containers(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/containers')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupContainer->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/containers')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_member_can_filter_containers_by_accessible_project(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/containers?project_id='.$this->groupProject->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupContainer->id);
    }

    public function test_outsider_cannot_filter_containers_by_foreign_project(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/containers?project_id='.$this->groupProject->id)
            ->assertForbidden();
    }

    // Container erstellen

    public function test_admin_and_product_owner_can_create_group_containers(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $name = 'Neue Spalte '.$user->id;

            $this->postJson('/api/containers', [
                'project_id' => $this->groupProject->id,
                'name' => $name,
                'position' => 1,
            ])->assertCreated();

            $this->assertDatabaseHas('containers', [
                'project_id' => $this->groupProject->id,
                'name' => $name,
                'position' => 1,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_create_group_containers(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/containers', [
                'project_id' => $this->groupProject->id,
                'name' => 'Unerlaubte Spalte',
                'position' => 1,
            ])->assertForbidden();
        }

        $this->assertDatabaseMissing('containers', [
            'project_id' => $this->groupProject->id,
            'name' => 'Unerlaubte Spalte',
        ]);
    }

    public function test_owner_can_create_personal_container(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/containers', [
            'project_id' => $this->personalProject->id,
            'name' => 'Neue persönliche Spalte',
            'position' => 1,
        ])->assertCreated();

        $this->assertDatabaseHas('containers', [
            'project_id' => $this->personalProject->id,
            'name' => 'Neue persönliche Spalte',
        ]);
    }

    public function test_shared_user_cannot_create_personal_container(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/containers', [
            'project_id' => $this->personalProject->id,
            'name' => 'Unerlaubte Spalte',
            'position' => 1,
        ])->assertForbidden();

        $this->assertDatabaseMissing('containers', [
            'project_id' => $this->personalProject->id,
            'name' => 'Unerlaubte Spalte',
        ]);
    }

    // Container bearbeiten

    public function test_admin_and_product_owner_can_update_group_container(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $name = 'Aktualisierte Spalte '.$user->id;

            $this->putJson("/api/containers/{$this->groupContainer->id}", [
                'name' => $name,
            ])->assertOk();

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
                'name' => $name,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_update_group_container(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/containers/{$this->groupContainer->id}", [
                'name' => 'Unerlaubte Änderung',
                'position' => 99,
                'force_status' => 'completed',
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('containers', [
            'id' => $this->groupContainer->id,
            'name' => 'In Bearbeitung',
            'position' => 0,
            'force_status' => null,
        ]);
    }

    public function test_owner_can_update_personal_container(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/containers/{$this->personalContainer->id}", [
            'name' => 'Aktualisierte persönliche Spalte',
        ])->assertOk();

        $this->assertDatabaseHas('containers', [
            'id' => $this->personalContainer->id,
            'name' => 'Aktualisierte persönliche Spalte',
        ]);
    }

    public function test_shared_user_cannot_update_personal_container(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->putJson("/api/containers/{$this->personalContainer->id}", [
            'name' => 'Unerlaubte Änderung',
        ])->assertForbidden();

        $this->assertDatabaseHas('containers', [
            'id' => $this->personalContainer->id,
            'name' => 'Persönliche Aufgaben',
        ]);
    }

    public function test_container_cannot_be_transferred_through_update(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/containers/{$this->groupContainer->id}", [
            'name' => 'Aktualisierte Spalte',
            'project_id' => $this->personalProject->id,
        ])->assertOk();

        $this->assertDatabaseHas('containers', [
            'id' => $this->groupContainer->id,
            'project_id' => $this->groupProject->id,
            'name' => 'Aktualisierte Spalte',
        ]);
    }

    // Force-Status

    public function test_admin_and_product_owner_can_change_force_status(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/containers/{$this->groupContainer->id}", [
                'force_status' => 'completed',
            ])->assertOk();

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
                'force_status' => 'completed',
            ]);

            $this->putJson("/api/containers/{$this->groupContainer->id}", [
                'force_status' => null,
            ])->assertOk();

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
                'force_status' => null,
            ]);
        }
    }

    public function test_invalid_force_status_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/containers/{$this->groupContainer->id}", [
            'force_status' => 'invalid_status',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('force_status');

        $this->assertDatabaseHas('containers', [
            'id' => $this->groupContainer->id,
            'force_status' => null,
        ]);
    }

    // Container löschen

    public function test_member_and_outsider_cannot_delete_group_container(): void
    {
        $task = $this->groupContainer->tasks()->create([
            'title' => 'Geschützte Aufgabe',
            'status' => 'open',
            'position' => 0,
        ]);

        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson("/api/containers/{$this->groupContainer->id}")
                ->assertForbidden();

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
            ]);

            $this->assertDatabaseHas('tasks', [
                'id' => $task->id,
                'container_id' => $this->groupContainer->id,
            ]);
        }
    }

    public function test_admin_can_delete_group_container(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/containers/{$this->groupContainer->id}")
            ->assertOk();

        $this->assertDatabaseMissing('containers', [
            'id' => $this->groupContainer->id,
        ]);
    }

    public function test_product_owner_can_delete_group_container(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->deleteJson("/api/containers/{$this->groupContainer->id}")
            ->assertOk();

        $this->assertDatabaseMissing('containers', [
            'id' => $this->groupContainer->id,
        ]);
    }

    public function test_owner_can_delete_personal_container(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/containers/{$this->personalContainer->id}")
            ->assertOk();

        $this->assertDatabaseMissing('containers', [
            'id' => $this->personalContainer->id,
        ]);
    }

    public function test_shared_user_cannot_delete_personal_container(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->deleteJson("/api/containers/{$this->personalContainer->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('containers', [
            'id' => $this->personalContainer->id,
        ]);
    }

    // Container sortieren

    public function test_admin_and_product_owner_can_reorder_group_container(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $this->patchJson("/api/containers/{$this->groupContainer->id}/reorder", [
                'position' => 5,
            ])->assertOk()
                ->assertJsonPath('success', true);

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
                'position' => 5,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_reorder_group_container(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->patchJson("/api/containers/{$this->groupContainer->id}/reorder", [
                'position' => 99,
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('containers', [
            'id' => $this->groupContainer->id,
            'position' => 0,
        ]);
    }

    public function test_admin_and_product_owner_can_update_container_position(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/containers/{$this->groupContainer->id}/position", [
                'position' => 3,
            ])->assertOk()
                ->assertJsonPath('success', true);

            $this->assertDatabaseHas('containers', [
                'id' => $this->groupContainer->id,
                'position' => 3,
            ]);
        }
    }

    public function test_member_and_outsider_cannot_update_container_position(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/containers/{$this->groupContainer->id}/position", [
                'position' => 99,
            ])->assertForbidden();
        }

        $this->assertDatabaseHas('containers', [
            'id' => $this->groupContainer->id,
            'position' => 0,
        ]);
    }

    // Alternativer Endpunkt zur Containererstellung

    public function test_nested_container_creation_cannot_bypass_authorization(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->postJson("/api/projects/{$this->groupProject->id}/containers", [
                'project_id' => $this->groupProject->id,
                'name' => 'Unerlaubte verschachtelte Spalte',
                'position' => 1,
            ])->assertForbidden();
        }

        $this->assertDatabaseMissing('containers', [
            'name' => 'Unerlaubte verschachtelte Spalte',
        ]);
    }

    public function test_admin_can_create_container_through_nested_endpoint(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/projects/{$this->groupProject->id}/containers", [
            'name' => 'Neue verschachtelte Spalte',
            'position' => 1,
        ])->assertCreated();

        $this->assertDatabaseHas('containers', [
            'project_id' => $this->groupProject->id,
            'name' => 'Neue verschachtelte Spalte',
        ]);
    }

    public function test_nested_container_creation_rejects_conflicting_project_id(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/projects/{$this->groupProject->id}/containers", [
            'project_id' => $this->personalProject->id,
            'name' => 'Widersprüchliche Projektzuordnung',
            'position' => 1,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('containers', [
            'name' => 'Widersprüchliche Projektzuordnung',
        ]);
    }
}
