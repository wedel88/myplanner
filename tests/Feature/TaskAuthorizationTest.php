<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskAuthorizationTest extends TestCase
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

    private Container $neutralContainer;

    private Container $completedContainer;

    private Task $groupTask;

    private Task $personalTask;

    private Task $unassignedTask;

    private Task $memberTask;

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
            'name' => 'Offene Aufgaben',
            'position' => 0,
            'force_status' => null,
        ]);

        $this->neutralContainer = Container::create([
            'project_id' => $this->groupProject->id,
            'name' => 'Weitere Aufgaben',
            'position' => 1,
            'force_status' => null,
        ]);

        $this->completedContainer = Container::create([
            'project_id' => $this->groupProject->id,
            'name' => 'Erledigt',
            'position' => 2,
            'force_status' => 'completed',
        ]);

        $this->personalContainer = Container::create([
            'project_id' => $this->personalProject->id,
            'name' => 'Persönliche Aufgaben',
            'position' => 0,
            'force_status' => null,
        ]);

        $this->groupTask = Task::create([
            'container_id' => $this->groupContainer->id,
            'title' => 'Aufgabe des Admins',
            'status' => 'open',
            'assigned_user_id' => $this->admin->id,
            'position' => 0,
        ]);

        $this->memberTask = Task::create([
            'container_id' => $this->groupContainer->id,
            'title' => 'Aufgabe des Members',
            'status' => 'open',
            'assigned_user_id' => $this->member->id,
            'position' => 1,
        ]);

        $this->unassignedTask = Task::create([
            'container_id' => $this->groupContainer->id,
            'title' => 'Freie Aufgabe',
            'status' => 'open',
            'position' => 2,
        ]);

        $this->personalTask = Task::create([
            'container_id' => $this->personalContainer->id,
            'title' => 'Private Aufgabe',
            'status' => 'open',
            'assigned_user_id' => $this->admin->id,
            'position' => 0,
        ]);
    }

    // Authentifizierung und Sichtbarkeit

    public function test_unauthenticated_user_cannot_access_tasks(): void
    {
        $this->getJson('/api/tasks')
            ->assertUnauthorized();

        $this->getJson("/api/tasks/{$this->groupTask->id}")
            ->assertUnauthorized();
    }

    public function test_group_members_can_view_group_tasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson("/api/tasks/{$this->groupTask->id}")
                ->assertOk()
                ->assertJsonPath('id', $this->groupTask->id);
        }
    }

    public function test_outsider_cannot_view_group_task(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson("/api/tasks/{$this->groupTask->id}")
            ->assertForbidden();
    }

    public function test_personal_task_is_private(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/tasks/{$this->personalTask->id}")
            ->assertForbidden();
    }

    public function test_owner_can_view_personal_task(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson("/api/tasks/{$this->personalTask->id}")
            ->assertOk();
    }

    public function test_shared_user_can_view_personal_task(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/tasks/{$this->personalTask->id}")
            ->assertOk();
    }

    public function test_former_group_member_loses_task_access(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->groupProject->users()->attach($this->member->id);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson("/api/tasks/{$this->memberTask->id}")
            ->assertForbidden();

        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_task_index_only_returns_accessible_tasks(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonMissing([
                'id' => $this->personalTask->id,
            ]);

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_member_can_filter_tasks_by_accessible_container(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/tasks?container_id='.$this->groupContainer->id)
            ->assertOk()
            ->assertJsonCount(3);
    }

    public function test_outsider_cannot_filter_tasks_by_foreign_container(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/tasks?container_id='.$this->groupContainer->id)
            ->assertForbidden();
    }

    // Aufgaben erstellen

    public function test_all_group_roles_can_create_tasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/tasks', [
                'container_id' => $this->groupContainer->id,
                'title' => 'Neue Aufgabe '.$user->id,
            ])->assertCreated()
                ->assertJsonPath('data.status', 'open');

            $this->assertDatabaseHas('tasks', [
                'container_id' => $this->groupContainer->id,
                'title' => 'Neue Aufgabe '.$user->id,
            ]);
        }
    }

    public function test_outsider_cannot_create_group_task(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Unerlaubte Aufgabe',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Unerlaubte Aufgabe',
        ]);
    }

    public function test_owner_can_create_personal_task(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/tasks', [
            'container_id' => $this->personalContainer->id,
            'title' => 'Neue private Aufgabe',
        ])->assertCreated();
    }

    public function test_shared_user_can_create_personal_task(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->personalContainer->id,
            'title' => 'Gemeinsame Aufgabe',
        ])->assertCreated();
    }

    public function test_member_cannot_assign_new_task_to_another_user(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Unerlaubte Zuweisung',
            'assigned_user_id' => $this->admin->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Unerlaubte Zuweisung',
        ]);
    }

    public function test_member_can_create_task_assigned_to_self(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Meine neue Aufgabe',
            'assigned_user_id' => $this->member->id,
        ])->assertCreated();

        $this->assertDatabaseHas('tasks', [
            'title' => 'Meine neue Aufgabe',
            'assigned_user_id' => $this->member->id,
        ]);
    }

    public function test_admin_and_product_owner_can_assign_new_tasks(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/tasks', [
                'container_id' => $this->groupContainer->id,
                'title' => 'Zugewiesene Aufgabe '.$user->id,
                'assigned_user_id' => $this->member->id,
            ])->assertCreated();

            $this->assertDatabaseHas('tasks', [
                'title' => 'Zugewiesene Aufgabe '.$user->id,
                'assigned_user_id' => $this->member->id,
            ]);
        }
    }

    public function test_admin_cannot_assign_new_task_to_outsider(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Ungültige Zuweisung',
            'assigned_user_id' => $this->outsider->id,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Ungültige Zuweisung',
        ]);
    }

    public function test_member_cannot_create_unassigned_completed_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Unerlaubter Status',
            'status' => 'completed',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Unerlaubter Status',
        ]);
    }

    public function test_member_cannot_bypass_status_rules_through_creation(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->completedContainer->id,
            'title' => 'Force-Status Umgehung',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Force-Status Umgehung',
        ]);
    }

    public function test_member_can_create_own_task_with_non_default_status(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Eigene laufende Aufgabe',
            'assigned_user_id' => $this->member->id,
            'status' => 'in_progress',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'in_progress');
    }

    // Verschachtelter Erstellungsendpunkt

    public function test_member_can_create_task_through_nested_endpoint(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson("/api/containers/{$this->groupContainer->id}/tasks", [
            'title' => 'Verschachtelte Aufgabe',
        ])->assertCreated();

        $this->assertDatabaseHas('tasks', [
            'container_id' => $this->groupContainer->id,
            'title' => 'Verschachtelte Aufgabe',
        ]);
    }

    public function test_outsider_cannot_create_task_through_nested_endpoint(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->postJson("/api/containers/{$this->groupContainer->id}/tasks", [
            'title' => 'Unerlaubte verschachtelte Aufgabe',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Unerlaubte verschachtelte Aufgabe',
        ]);
    }

    public function test_nested_creation_rejects_conflicting_container_id(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/containers/{$this->groupContainer->id}/tasks", [
            'container_id' => $this->personalContainer->id,
            'title' => 'Widersprüchliche Containerzuordnung',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('tasks', [
            'title' => 'Widersprüchliche Containerzuordnung',
        ]);
    }

    // Allgemeine Bearbeitung

    public function test_member_can_edit_general_fields_of_foreign_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'title' => 'Bearbeiteter Titel',
            'description' => 'Neue Beschreibung',
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'title' => 'Bearbeiteter Titel',
            'description' => 'Neue Beschreibung',
            'status' => 'open',
            'assigned_user_id' => $this->admin->id,
        ]);
    }

    public function test_outsider_cannot_update_group_task(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'title' => 'Unerlaubte Änderung',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'title' => 'Aufgabe des Admins',
        ]);
    }

    // Aufgabenzuweisung und Übernahme

    public function test_admin_and_product_owner_can_reassign_tasks(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            $this->groupTask->update([
                'assigned_user_id' => $this->admin->id,
            ]);

            Sanctum::actingAs($user);

            $this->putJson("/api/tasks/{$this->groupTask->id}", [
                'assigned_user_id' => $this->member->id,
            ])->assertOk();

            $this->assertDatabaseHas('tasks', [
                'id' => $this->groupTask->id,
                'assigned_user_id' => $this->member->id,
            ]);
        }
    }

    public function test_admin_cannot_assign_task_to_outsider(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'assigned_user_id' => $this->outsider->id,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'assigned_user_id' => $this->admin->id,
        ]);
    }

    public function test_member_cannot_assign_task_to_another_user(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'assigned_user_id' => $this->admin->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'assigned_user_id' => null,
        ]);
    }

    public function test_member_can_claim_unassigned_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'assigned_user_id' => $this->member->id,
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'assigned_user_id' => $this->member->id,
        ]);
    }

    public function test_member_cannot_claim_already_assigned_task(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'assigned_user_id' => $this->member->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'assigned_user_id' => $this->admin->id,
        ]);
    }

    public function test_member_cannot_remove_own_assignment(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->memberTask->id}", [
            'assigned_user_id' => null,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'assigned_user_id' => $this->member->id,
        ]);
    }

    public function test_admin_can_remove_task_assignment(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/tasks/{$this->memberTask->id}", [
            'assigned_user_id' => null,
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'assigned_user_id' => null,
        ]);
    }

    public function test_group_project_owner_cannot_bypass_member_role(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'assigned_user_id' => $this->admin->id,
        ])->assertForbidden();
    }

    // Statusberechtigungen

    public function test_admin_and_product_owner_can_change_foreign_task_status(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            $this->memberTask->update([
                'status' => 'open',
            ]);

            Sanctum::actingAs($user);

            $this->putJson("/api/tasks/{$this->memberTask->id}", [
                'status' => 'completed',
            ])->assertOk();

            $this->assertDatabaseHas('tasks', [
                'id' => $this->memberTask->id,
                'status' => 'completed',
            ]);
        }
    }

    public function test_admin_can_change_unassigned_task_status(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'status' => 'in_progress',
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'status' => 'in_progress',
        ]);
    }

    public function test_member_can_change_own_task_status(): void
    {
        Sanctum::actingAs($this->member);

        foreach ([
            'in_progress',
            'completed',
            'closed_incomplete',
            'open',
        ] as $status) {
            $payload = [
                'status' => $status,
            ];

            // Ein bewusster Aufgabenabbruch erfordert eine Begründung.
            if ($status === 'closed_incomplete') {
                $payload['cancellation_reason'] =
                    'Die Aufgabe wird nicht mehr benötigt.';
            }

            $this->putJson(
                "/api/tasks/{$this->memberTask->id}",
                $payload
            )->assertOk();

            $this->assertDatabaseHas('tasks', [
                'id' => $this->memberTask->id,
                'status' => $status,
            ]);
        }
    }

    public function test_member_cannot_change_foreign_task_status(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'status' => 'completed',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'status' => 'open',
        ]);
    }

    public function test_member_cannot_change_unassigned_task_status(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'status' => 'in_progress',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'status' => 'open',
        ]);
    }

    public function test_member_can_claim_task_and_change_status_in_same_request(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->unassignedTask->id}", [
            'assigned_user_id' => $this->member->id,
            'status' => 'in_progress',
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'assigned_user_id' => $this->member->id,
            'status' => 'in_progress',
        ]);
    }

    public function test_member_cannot_steal_task_and_change_status(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'assigned_user_id' => $this->member->id,
            'status' => 'completed',
            'title' => 'Unerlaubte Änderung',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'assigned_user_id' => $this->admin->id,
            'status' => 'open',
            'title' => 'Aufgabe des Admins',
        ]);
    }

    public function test_invalid_task_status_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'status' => 'invalid_status',
        ])->assertUnprocessable();
    }

    // Aufgaben verschieben

    public function test_member_can_move_foreign_task_without_status_change(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->groupTask->id}/move", [
            'container_id' => $this->neutralContainer->id,
            'position' => 3,
        ])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'container_id' => $this->neutralContainer->id,
            'position' => 3,
            'status' => 'open',
        ]);
    }

    public function test_member_can_move_own_task_into_force_status_container(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->memberTask->id}/move", [
            'container_id' => $this->completedContainer->id,
            'position' => 0,
        ])->assertOk()
            ->assertJsonPath('new_status', 'completed');

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'container_id' => $this->completedContainer->id,
            'status' => 'completed',
        ]);
    }

    public function test_member_cannot_move_foreign_task_into_force_status_container(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->groupTask->id}/move", [
            'container_id' => $this->completedContainer->id,
            'position' => 0,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'container_id' => $this->groupContainer->id,
            'status' => 'open',
        ]);
    }

    public function test_member_cannot_move_unassigned_task_into_force_status_container(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->unassignedTask->id}/move", [
            'container_id' => $this->completedContainer->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->unassignedTask->id,
            'container_id' => $this->groupContainer->id,
            'status' => 'open',
        ]);
    }

    public function test_admin_and_product_owner_can_move_foreign_tasks_with_status_change(): void
    {
        foreach ([$this->admin, $this->productOwner] as $user) {
            $this->memberTask->update([
                'container_id' => $this->groupContainer->id,
                'status' => 'open',
            ]);

            Sanctum::actingAs($user);

            $this->patchJson("/api/tasks/{$this->memberTask->id}/move", [
                'container_id' => $this->completedContainer->id,
            ])->assertOk();

            $this->assertDatabaseHas('tasks', [
                'id' => $this->memberTask->id,
                'container_id' => $this->completedContainer->id,
                'status' => 'completed',
            ]);
        }
    }

    public function test_outsider_cannot_move_group_task(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->patchJson("/api/tasks/{$this->groupTask->id}/move", [
            'container_id' => $this->neutralContainer->id,
        ])->assertForbidden();
    }

    public function test_member_cannot_move_task_into_inaccessible_project(): void
    {
        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->memberTask->id}/move", [
            'container_id' => $this->personalContainer->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'container_id' => $this->groupContainer->id,
        ]);
    }

    public function test_admin_cannot_move_task_between_projects(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/tasks/{$this->groupTask->id}/move", [
            'container_id' => $this->personalContainer->id,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'container_id' => $this->groupContainer->id,
        ]);
    }

    public function test_member_cannot_bypass_force_status_through_update(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'container_id' => $this->completedContainer->id,
            'status' => 'open',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'container_id' => $this->groupContainer->id,
            'status' => 'open',
        ]);
    }

    public function test_member_cannot_move_task_into_foreign_project_through_update(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/tasks/{$this->memberTask->id}", [
            'container_id' => $this->personalContainer->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'container_id' => $this->groupContainer->id,
        ]);
    }

    public function test_admin_cannot_transfer_task_between_projects_through_update(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/tasks/{$this->groupTask->id}", [
            'container_id' => $this->personalContainer->id,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'container_id' => $this->groupContainer->id,
        ]);
    }

    public function test_moving_task_resets_ready_flag(): void
    {
        $this->memberTask->update([
            'is_ready' => true,
        ]);

        Sanctum::actingAs($this->member);

        $this->patchJson("/api/tasks/{$this->memberTask->id}/move", [
            'container_id' => $this->neutralContainer->id,
        ])->assertOk()
            ->assertJsonPath('is_ready', false);

        $this->assertDatabaseHas('tasks', [
            'id' => $this->memberTask->id,
            'is_ready' => false,
        ]);
    }

    // Aufgaben sortieren

    public function test_all_group_roles_can_reorder_tasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->patchJson("/api/tasks/{$this->groupTask->id}/reorder", [
                'position' => 5,
            ])->assertOk()
                ->assertJsonPath('success', true);

            $this->assertDatabaseHas('tasks', [
                'id' => $this->groupTask->id,
                'position' => 5,
            ]);
        }
    }

    public function test_outsider_cannot_reorder_tasks(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->patchJson("/api/tasks/{$this->groupTask->id}/reorder", [
            'position' => 99,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->groupTask->id,
            'position' => 0,
        ]);
    }

    // Aufgaben löschen

    public function test_member_and_outsider_cannot_delete_group_task(): void
    {
        foreach ([$this->member, $this->outsider] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson("/api/tasks/{$this->memberTask->id}")
                ->assertForbidden();

            $this->assertDatabaseHas('tasks', [
                'id' => $this->memberTask->id,
            ]);
        }
    }

    public function test_admin_can_delete_group_task(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/tasks/{$this->groupTask->id}")
            ->assertOk();

        $this->assertDatabaseMissing('tasks', [
            'id' => $this->groupTask->id,
        ]);
    }

    public function test_product_owner_can_delete_group_task(): void
    {
        Sanctum::actingAs($this->productOwner);

        $this->deleteJson("/api/tasks/{$this->groupTask->id}")
            ->assertOk();

        $this->assertDatabaseMissing('tasks', [
            'id' => $this->groupTask->id,
        ]);
    }

    public function test_owner_can_delete_personal_task(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/tasks/{$this->personalTask->id}")
            ->assertOk();

        $this->assertDatabaseMissing('tasks', [
            'id' => $this->personalTask->id,
        ]);
    }

    public function test_shared_user_cannot_delete_personal_task(): void
    {
        $this->personalProject->users()->attach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->deleteJson("/api/tasks/{$this->personalTask->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->personalTask->id,
        ]);
    }
}
