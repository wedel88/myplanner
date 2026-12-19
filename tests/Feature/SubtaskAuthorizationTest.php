<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Group;
use App\Models\Project;
use App\Models\Subtask;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubtaskAuthorizationTest extends TestCase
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

    private Subtask $groupSubtask;

    private Subtask $personalSubtask;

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
            'assigned_user_id' => $this->admin->id,
            'position' => 0,
        ]);

        $this->groupSubtask = Subtask::create([
            'task_id' => $this->groupTask->id,
            'title' => 'Gruppen-Subtask',
            'is_completed' => false,
        ]);

        $this->personalSubtask = Subtask::create([
            'task_id' => $this->personalTask->id,
            'title' => 'Privater Subtask',
            'is_completed' => false,
        ]);
    }

    // Authentifizierung und Sichtbarkeit

    public function test_unauthenticated_user_cannot_access_subtasks(): void
    {
        $this->getJson('/api/subtasks')
            ->assertUnauthorized();

        $this->getJson("/api/subtasks/{$this->groupSubtask->id}")
            ->assertUnauthorized();
    }

    public function test_all_group_roles_can_view_group_subtasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson("/api/subtasks/{$this->groupSubtask->id}")
                ->assertOk()
                ->assertJsonPath('id', $this->groupSubtask->id);
        }
    }

    public function test_outsider_cannot_view_group_subtask(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/subtasks/{$this->groupSubtask->id}")
            ->assertForbidden();
    }

    public function test_personal_subtask_is_private(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertForbidden();
    }

    public function test_owner_can_view_personal_subtask(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertOk();
    }

    public function test_shared_user_can_view_personal_subtask(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertOk();
    }

    public function test_former_group_member_loses_subtask_access(): void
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

        $this->getJson("/api/subtasks/{$this->groupSubtask->id}")
            ->assertForbidden();

        $this->getJson('/api/subtasks')
            ->assertOk()
            ->assertJsonCount(0);

        $this->putJson("/api/subtasks/{$this->groupSubtask->id}", [
            'is_completed' => true,
        ])->assertForbidden();

        $this->deleteJson("/api/subtasks/{$this->groupSubtask->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->groupSubtask->id,
            'is_completed' => false,
        ]);
    }

    public function test_subtask_index_only_returns_accessible_subtasks(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/subtasks')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupSubtask->id);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/subtasks')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_member_can_filter_subtasks_by_accessible_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/subtasks?task_id='.$this->groupTask->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $this->groupSubtask->id);
    }

    public function test_outsider_cannot_filter_subtasks_by_foreign_task(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/subtasks?task_id='.$this->groupTask->id)
            ->assertForbidden();
    }

    // Subtasks erstellen

    public function test_all_group_roles_can_create_subtasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/subtasks', [
                'task_id' => $this->groupTask->id,
                'title' => 'Neuer Subtask '.$user->id,
            ])->assertCreated()
                ->assertJsonPath('data.is_completed', false);

            $this->assertDatabaseHas('subtasks', [
                'task_id' => $this->groupTask->id,
                'title' => 'Neuer Subtask '.$user->id,
                'is_completed' => false,
            ]);
        }
    }

    public function test_outsider_cannot_create_group_subtask(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->postJson('/api/subtasks', [
            'task_id' => $this->groupTask->id,
            'title' => 'Unerlaubter Subtask',
        ])->assertForbidden();

        $this->assertDatabaseMissing('subtasks', [
            'title' => 'Unerlaubter Subtask',
        ]);
    }

    public function test_member_cannot_create_subtask_in_private_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/subtasks', [
            'task_id' => $this->personalTask->id,
            'title' => 'Unerlaubter privater Subtask',
        ])->assertForbidden();

        $this->assertDatabaseMissing('subtasks', [
            'title' => 'Unerlaubter privater Subtask',
        ]);
    }

    public function test_owner_can_create_personal_subtask(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/subtasks', [
            'task_id' => $this->personalTask->id,
            'title' => 'Neuer privater Subtask',
        ])->assertCreated();
    }

    public function test_shared_user_can_create_personal_subtask(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/subtasks', [
            'task_id' => $this->personalTask->id,
            'title' => 'Gemeinsamer Subtask',
        ])->assertCreated();
    }

    public function test_null_completion_value_defaults_to_false(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/subtasks', [
            'task_id' => $this->groupTask->id,
            'title' => 'Subtask mit Nullwert',
            'is_completed' => null,
        ])->assertCreated()
            ->assertJsonPath('data.is_completed', false);

        $this->assertDatabaseHas('subtasks', [
            'title' => 'Subtask mit Nullwert',
            'is_completed' => false,
        ]);
    }

    // Subtasks bearbeiten

    public function test_all_group_roles_can_update_subtasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/subtasks/{$this->groupSubtask->id}", [
                'title' => 'Bearbeitet '.$user->id,
            ])->assertOk();

            $this->assertDatabaseHas('subtasks', [
                'id' => $this->groupSubtask->id,
                'title' => 'Bearbeitet '.$user->id,
            ]);
        }
    }

    public function test_member_can_toggle_foreign_task_subtask(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([true, false] as $completed) {
            $this->putJson("/api/subtasks/{$this->groupSubtask->id}", [
                'is_completed' => $completed,
            ])->assertOk()
                ->assertJsonPath('data.is_completed', $completed);

            $this->assertDatabaseHas('subtasks', [
                'id' => $this->groupSubtask->id,
                'is_completed' => $completed,
            ]);

            $this->assertDatabaseHas('tasks', [
                'id' => $this->groupTask->id,
                'status' => 'open',
                'assigned_user_id' => $this->admin->id,
            ]);
        }
    }

    public function test_outsider_cannot_update_group_subtask(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->putJson("/api/subtasks/{$this->groupSubtask->id}", [
            'title' => 'Unerlaubte Änderung',
            'is_completed' => true,
        ])->assertForbidden();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->groupSubtask->id,
            'title' => 'Gruppen-Subtask',
            'is_completed' => false,
        ]);
    }

    public function test_member_cannot_update_private_subtask(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/subtasks/{$this->personalSubtask->id}", [
            'is_completed' => true,
        ])->assertForbidden();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->personalSubtask->id,
            'is_completed' => false,
        ]);
    }

    public function test_owner_can_update_personal_subtask(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/subtasks/{$this->personalSubtask->id}", [
            'is_completed' => true,
        ])->assertOk();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->personalSubtask->id,
            'is_completed' => true,
        ]);
    }

    public function test_shared_user_can_update_personal_subtask(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->putJson("/api/subtasks/{$this->personalSubtask->id}", [
            'is_completed' => true,
        ])->assertOk();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->personalSubtask->id,
            'is_completed' => true,
        ]);
    }

    public function test_subtask_cannot_be_transferred_through_update(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/subtasks/{$this->groupSubtask->id}", [
            'task_id' => $this->personalTask->id,
            'title' => 'Neuer Titel',
        ])->assertOk();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->groupSubtask->id,
            'task_id' => $this->groupTask->id,
            'title' => 'Neuer Titel',
        ]);
    }

    // Subtasks löschen

    public function test_all_group_roles_can_delete_subtasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            $subtask = Subtask::create([
                'task_id' => $this->groupTask->id,
                'title' => 'Subtask zum Löschen',
                'is_completed' => false,
            ]);

            Sanctum::actingAs($user);

            $this->deleteJson("/api/subtasks/{$subtask->id}")
                ->assertOk();

            $this->assertDatabaseMissing('subtasks', [
                'id' => $subtask->id,
            ]);
        }

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
        ]);
    }

    public function test_outsider_cannot_delete_group_subtask(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->deleteJson("/api/subtasks/{$this->groupSubtask->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->groupSubtask->id,
        ]);
    }

    public function test_member_cannot_delete_private_subtask(): void
    {
        Sanctum::actingAs($this->member);

        $this->deleteJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('subtasks', [
            'id' => $this->personalSubtask->id,
        ]);
    }

    public function test_owner_can_delete_personal_subtask(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertOk();

        $this->assertDatabaseMissing('subtasks', [
            'id' => $this->personalSubtask->id,
        ]);
    }

    public function test_shared_user_can_delete_personal_subtask(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->deleteJson("/api/subtasks/{$this->personalSubtask->id}")
            ->assertOk();

        $this->assertDatabaseMissing('subtasks', [
            'id' => $this->personalSubtask->id,
        ]);
    }
}
