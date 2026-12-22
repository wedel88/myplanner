<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardAuthorizationTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-22 14:30:00'));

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
            'name' => 'Group project',
            'user_id' => $this->admin->id,
            'group_id' => $this->group->id,
        ]);

        $this->personalProject = Project::create([
            'name' => 'Personal project',
            'user_id' => $this->admin->id,
        ]);

        $this->groupTask = $this->createTask(
            $this->groupProject,
            ['title' => 'Group task']
        );

        $this->personalTask = $this->createTask(
            $this->personalProject,
            ['title' => 'Personal task']
        );
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function createTask(
        Project $project,
        array $attributes = []
    ): Task {
        $container = Container::create([
            'project_id' => $project->id,
            'name' => 'Test container',
            'position' => 0,
        ]);

        return Task::create(array_merge([
            'container_id' => $container->id,
            'title' => 'Test task',
            'status' => 'open',
            'position' => 0,
        ], $attributes));
    }

    private function completeTask(
        Task $task,
        string $timestamp
    ): void {
        Task::whereKey($task->id)->update([
            'status' => 'completed',
            'updated_at' => Carbon::parse($timestamp),
        ]);
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->getJson('/api/dashboard/tasks')
            ->assertUnauthorized();
    }

    public function test_guest_cannot_access_chart_data(): void
    {
        $this->getJson('/api/dashboard/chart-data')
            ->assertUnauthorized();
    }

    public function test_all_group_roles_can_access_group_tasks(): void
    {
        foreach ([
            $this->admin,
            $this->productOwner,
            $this->member,
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/dashboard/tasks')
                ->assertOk()
                ->assertJsonFragment([
                    'title' => 'Group task',
                ])
                ->assertJsonFragment([
                    'name' => 'Group project',
                ]);
        }
    }

    public function test_outsider_cannot_access_group_resources(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(0, 'tasks')
            ->assertJsonCount(0, 'projects')
            ->assertJsonCount(0, 'groups')
            ->assertJsonPath('stats.total', 0);
    }

    public function test_owner_can_access_personal_project(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(2, 'projects')
            ->assertJsonCount(2, 'tasks')
            ->assertJsonFragment([
                'title' => 'Personal task',
            ]);
    }

    public function test_personal_projects_are_private(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'projects')
            ->assertJsonCount(1, 'tasks')
            ->assertJsonMissing([
                'name' => 'Personal project',
            ])
            ->assertJsonMissing([
                'title' => 'Personal task',
            ]);
    }

    public function test_shared_user_can_access_personal_project(): void
    {
        $this->personalProject->users()->attach(
            $this->member->id
        );

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(2, 'projects')
            ->assertJsonCount(2, 'tasks')
            ->assertJsonFragment([
                'title' => 'Personal task',
            ]);
    }

    public function test_revoked_shared_access_removes_dashboard_resources(): void
    {
        $this->personalProject->users()->attach(
            $this->member->id
        );

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(2, 'tasks');

        $this->personalProject->users()->detach(
            $this->member->id
        );

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'tasks')
            ->assertJsonMissing([
                'title' => 'Personal task',
            ]);
    }

    public function test_former_group_member_loses_dashboard_access(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'tasks');

        $this->group->users()->detach($this->member->id);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(0, 'tasks')
            ->assertJsonCount(0, 'projects')
            ->assertJsonCount(0, 'groups');
    }

    public function test_project_ownership_does_not_override_group_membership(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(0, 'projects')
            ->assertJsonCount(0, 'tasks')
            ->assertJsonPath('stats.total', 0);
    }

    public function test_direct_project_membership_does_not_override_group_membership(): void
    {
        $this->groupProject->users()->attach(
            $this->outsider->id
        );

        Sanctum::actingAs($this->outsider);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(0, 'projects')
            ->assertJsonCount(0, 'tasks');
    }

    public function test_dashboard_only_returns_users_own_groups(): void
    {
        Group::create([
            'name' => 'Foreign group',
            'created_by_user_id' => $this->outsider->id,
        ]);

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonCount(1, 'groups')
            ->assertJsonPath('groups.0.id', $this->group->id)
            ->assertJsonMissing([
                'name' => 'Foreign group',
            ]);
    }

    public function test_statistics_only_include_accessible_tasks(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:00:00'
        );

        $this->completeTask(
            $this->personalTask,
            '2026-12-22 11:00:00'
        );

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.completed', 1)
            ->assertJsonPath('stats.pending', 0)
            ->assertJsonPath('stats.completed_today', 1)
            ->assertJsonPath('stats.completed_week', 1)
            ->assertJsonPath('stats.completed_month', 1);
    }

    public function test_pending_statistics_exclude_foreign_tasks(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.pending', 1)
            ->assertJsonPath('stats.completed', 0);
    }

    public function test_overdue_statistics_exclude_foreign_tasks(): void
    {
        Task::whereKey($this->personalTask->id)->update([
            'due_at' => Carbon::now()->subDay(),
        ]);

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/tasks')
            ->assertOk()
            ->assertJsonPath('stats.overdue', 0);
    }

    public function test_chart_data_excludes_foreign_completed_tasks(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:15:00'
        );

        $this->completeTask(
            $this->personalTask,
            '2026-12-22 10:45:00'
        );

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/chart-data?range=today')
            ->assertOk()
            ->assertJsonCount(24)
            ->assertJsonPath('10.label', '10:00')
            ->assertJsonPath('10.value', 1);
    }

    public function test_outsider_receives_empty_chart_statistics(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:00:00'
        );

        Sanctum::actingAs($this->outsider);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )->assertOk();

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_former_group_member_cannot_access_chart_statistics(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:00:00'
        );

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )->assertOk();

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_project_ownership_cannot_bypass_chart_authorization(): void
    {
        $this->groupProject->update([
            'user_id' => $this->member->id,
        ]);

        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:00:00'
        );

        $this->group->users()->detach($this->member->id);

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )->assertOk();

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_direct_project_membership_cannot_bypass_chart_authorization(): void
    {
        $this->groupProject->users()->attach(
            $this->outsider->id
        );

        $this->completeTask(
            $this->groupTask,
            '2026-12-22 10:00:00'
        );

        Sanctum::actingAs($this->outsider);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )->assertOk();

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_revoked_shared_access_removes_chart_statistics(): void
    {
        $this->personalProject->users()->attach(
            $this->member->id
        );

        $this->completeTask(
            $this->personalTask,
            '2026-12-22 10:00:00'
        );

        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/chart-data?range=today')
            ->assertOk()
            ->assertJsonPath('10.value', 1);

        $this->personalProject->users()->detach(
            $this->member->id
        );

        $this->getJson('/api/dashboard/chart-data?range=today')
            ->assertOk()
            ->assertJsonPath('10.value', 0);
    }

    public function test_today_chart_groups_completed_tasks_by_hour(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 09:15:00'
        );

        $secondTask = $this->createTask($this->groupProject);

        $this->completeTask(
            $secondTask,
            '2026-12-22 09:45:00'
        );

        $thirdTask = $this->createTask($this->groupProject);

        $this->completeTask(
            $thirdTask,
            '2026-12-22 11:00:00'
        );

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )
            ->assertOk()
            ->assertJsonCount(24)
            ->assertJsonPath('8.value', 0)
            ->assertJsonPath('9.value', 2)
            ->assertJsonPath('10.value', 0)
            ->assertJsonPath('11.value', 1);

        $this->assertSame(
            3,
            collect($response->json())->sum('value')
        );
    }

    public function test_yesterday_chart_excludes_today(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-21 16:00:00'
        );

        $todayTask = $this->createTask($this->groupProject);

        $this->completeTask(
            $todayTask,
            '2026-12-22 10:00:00'
        );

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=yesterday'
        )
            ->assertOk()
            ->assertJsonCount(24)
            ->assertJsonPath('16.value', 1)
            ->assertJsonPath('10.value', 0);

        $this->assertSame(
            1,
            collect($response->json())->sum('value')
        );
    }

    public function test_week_chart_contains_seven_calendar_days(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-16 00:00:00'
        );

        $oldTask = $this->createTask($this->groupProject);

        $this->completeTask(
            $oldTask,
            '2026-12-15 23:59:59'
        );

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=7_days'
        )
            ->assertOk()
            ->assertJsonCount(7)
            ->assertJsonPath('0.label', '16.12.')
            ->assertJsonPath('0.value', 1)
            ->assertJsonPath('6.label', '22.12.');

        $this->assertSame(
            1,
            collect($response->json())->sum('value')
        );
    }

    public function test_month_chart_contains_thirty_calendar_days(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-11-23 00:00:00'
        );

        $oldTask = $this->createTask($this->groupProject);

        $this->completeTask(
            $oldTask,
            '2026-11-22 23:59:59'
        );

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=month'
        )
            ->assertOk()
            ->assertJsonCount(30)
            ->assertJsonPath('0.label', '23.11.')
            ->assertJsonPath('0.value', 1)
            ->assertJsonPath('29.label', '22.12.');

        $this->assertSame(
            1,
            collect($response->json())->sum('value')
        );
    }

    public function test_chart_excludes_uncompleted_tasks(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )->assertOk();

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_chart_excludes_future_timestamps(): void
    {
        $this->completeTask(
            $this->groupTask,
            '2026-12-22 18:00:00'
        );

        Sanctum::actingAs($this->member);

        $response = $this->getJson(
            '/api/dashboard/chart-data?range=today'
        )
            ->assertOk()
            ->assertJsonPath('18.value', 0);

        $this->assertSame(
            0,
            collect($response->json())->sum('value')
        );
    }

    public function test_chart_defaults_to_seven_days(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/chart-data')
            ->assertOk()
            ->assertJsonCount(7);
    }

    public function test_invalid_chart_range_is_rejected(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/chart-data?range=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['range']);
    }

    public function test_array_chart_range_is_rejected(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/dashboard/chart-data?range[]=today')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['range']);
    }
}
