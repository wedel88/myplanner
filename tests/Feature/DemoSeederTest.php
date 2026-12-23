<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_creates_expected_records(): void
    {
        $this->seed(DemoSeeder::class);

        $expectedCounts = [
            'users' => 7,
            'groups' => 1,
            'group_user' => 5,
            'projects' => 9,
            'containers' => 42,
            'tasks' => 185,
            'subtasks' => 417,
            'comments' => 33,
            'attachments' => 0,
            'personal_access_tokens' => 0,
        ];

        foreach ($expectedCounts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
    }

    public function test_demo_group_has_correct_members_and_roles(): void
    {
        $this->seed(DemoSeeder::class);

        $groupId = DB::table('groups')
            ->where('name', 'Tourist Guide Hamburg UG')
            ->value('id');

        $this->assertNotNull($groupId);

        $expectedRoles = [
            'alex@myplanner.example' => 'admin',
            'sarah@myplanner.example' => 'product_owner',
            'daniel@myplanner.example' => 'member',
            'laura@myplanner.example' => 'member',
            'michael@myplanner.example' => 'member',
        ];

        foreach ($expectedRoles as $email => $role) {
            $userId = DB::table('users')
                ->where('email', $email)
                ->value('id');

            $this->assertNotNull($userId);

            $this->assertDatabaseHas('group_user', [
                'group_id' => $groupId,
                'user_id' => $userId,
                'role' => $role,
            ]);
        }

        foreach ([
            'julia@myplanner.example',
            'thomas@myplanner.example',
        ] as $email) {
            $userId = DB::table('users')
                ->where('email', $email)
                ->value('id');

            $this->assertNotNull($userId);

            $this->assertDatabaseMissing('group_user', [
                'group_id' => $groupId,
                'user_id' => $userId,
            ]);
        }
    }

    public function test_demo_projects_have_correct_types(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(
            6,
            DB::table('projects')
                ->whereNull('group_id')
                ->count()
        );

        $this->assertSame(
            3,
            DB::table('projects')
                ->whereNotNull('group_id')
                ->count()
        );

        $this->assertSame(
            1,
            DB::table('projects')
                ->where('is_archived', true)
                ->count()
        );

        $this->assertSame(
            1,
            DB::table('projects')
                ->where('is_template', true)
                ->count()
        );

        $this->assertDatabaseHas('projects', [
            'name' => 'Reiseplanung 2026',
            'is_archived' => true,
            'is_template' => false,
        ]);

        $this->assertDatabaseHas('projects', [
            'name' => 'Veranstaltungsplanung',
            'is_archived' => false,
            'is_template' => true,
        ]);
    }

    public function test_personal_projects_have_correct_owners(): void
    {
        $this->seed(DemoSeeder::class);

        $expectedOwners = [
            'MyPlanner – Entwicklungsroadmap' => 'alex@myplanner.example',
            'Praktikumssuche 2027' => 'alex@myplanner.example',
            'Wohnungswechsel' => 'julia@myplanner.example',
            'Weiterbildung & Entwicklung' => 'thomas@myplanner.example',
            'Reiseplanung 2026' => 'alex@myplanner.example',
            'Veranstaltungsplanung' => 'alex@myplanner.example',
        ];

        foreach ($expectedOwners as $projectName => $email) {
            $userId = DB::table('users')
                ->where('email', $email)
                ->value('id');

            $this->assertNotNull($userId);

            $this->assertDatabaseHas('projects', [
                'name' => $projectName,
                'user_id' => $userId,
                'group_id' => null,
            ]);
        }
    }

    public function test_recurring_tasks_have_correct_configuration(): void
    {
        $this->seed(DemoSeeder::class);

        $expectedCounts = [
            'none' => 156,
            'daily' => 13,
            'weekly' => 10,
            'monthly' => 6,
        ];

        foreach ($expectedCounts as $recurrence => $count) {
            $this->assertSame(
                $count,
                DB::table('tasks')
                    ->where('recurrence', $recurrence)
                    ->count()
            );
        }

        $this->assertSame(
            0,
            DB::table('tasks')
                ->whereNotNull('recurrence_parent_id')
                ->count()
        );

        $this->assertSame(
            0,
            DB::table('tasks')
                ->where('recurrence', 'weekly')
                ->where(function ($query) {
                    $query
                        ->whereNull('recurrence_day_of_week')
                        ->orWhereNotBetween(
                            'recurrence_day_of_week',
                            [1, 7]
                        );
                })
                ->count()
        );

        // Monatliche Serien benötigen entweder einen gültigen
        // Kalendertag oder die ausdrückliche Monatsende-Regel.
        $this->assertSame(
            0,
            DB::table('tasks')
                ->where('recurrence', 'monthly')
                ->where(function ($query) {
                    $query
                        ->where(function ($fixedDay) {
                            $fixedDay
                                ->where('recurrence_last_day_of_month', false)
                                ->where(function ($invalidDay) {
                                    $invalidDay
                                        ->whereNull('recurrence_day_of_month')
                                        ->orWhere('recurrence_day_of_month', '<', 1)
                                        ->orWhere('recurrence_day_of_month', '>', 31);
                                });
                        })
                        ->orWhere(function ($lastDay) {
                            $lastDay
                                ->where('recurrence_last_day_of_month', true)
                                ->whereNotNull('recurrence_day_of_month');
                        });
                })
                ->count()
        );
    }

    public function test_all_tasks_have_valid_original_containers(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(
            0,
            DB::table('tasks')
                ->whereNull('original_container_id')
                ->count()
        );

        $this->assertSame(
            0,
            DB::table('tasks')
                ->leftJoin(
                    'containers',
                    'tasks.original_container_id',
                    '=',
                    'containers.id'
                )
                ->whereNull('containers.id')
                ->count()
        );

        $this->assertSame(
            0,
            DB::table('tasks')
                ->whereColumn(
                    'container_id',
                    '!=',
                    'original_container_id'
                )
                ->count()
        );
    }

    public function test_template_tasks_have_no_assignees_or_dates(): void
    {
        $this->seed(DemoSeeder::class);

        $templateId = DB::table('projects')
            ->where('is_template', true)
            ->value('id');

        $this->assertNotNull($templateId);

        $containerIds = DB::table('containers')
            ->where('project_id', $templateId)
            ->pluck('id');

        $tasks = DB::table('tasks')
            ->whereIn('container_id', $containerIds)
            ->get();

        $this->assertCount(10, $tasks);

        foreach ($tasks as $task) {
            $this->assertSame('open', $task->status);
            $this->assertNull($task->assigned_user_id);
            $this->assertNull($task->planned_start_at);
            $this->assertNull($task->due_at);
            $this->assertSame('none', $task->recurrence);
        }
    }

    public function test_archived_project_contains_completed_tasks(): void
    {
        $this->seed(DemoSeeder::class);

        $projectId = DB::table('projects')
            ->where('is_archived', true)
            ->value('id');

        $this->assertNotNull($projectId);

        $containerIds = DB::table('containers')
            ->where('project_id', $projectId)
            ->pluck('id');

        $tasks = DB::table('tasks')
            ->whereIn('container_id', $containerIds)
            ->get();

        $this->assertCount(10, $tasks);

        foreach ($tasks as $task) {
            $this->assertSame('completed', $task->status);
            $this->assertNotNull($task->due_at);
        }
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->freezeTime();

        $this->seed(DemoSeeder::class);

        $before = $this->databaseChecksums();

        $this->travel(1)->hours();

        $this->seed(DemoSeeder::class);

        $after = $this->databaseChecksums();

        $this->assertSame($before, $after);
    }

    public function test_demo_seeder_is_blocked_in_production(): void
    {
        $exception = null;

        $this->app->instance('env', 'production');

        try {
            $this->app->make(DemoSeeder::class)->run();
        } catch (RuntimeException $caughtException) {
            $exception = $caughtException;
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertInstanceOf(
            RuntimeException::class,
            $exception
        );

        $this->assertSame(
            'Demo data is only allowed in local and testing environments.',
            $exception->getMessage()
        );

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('groups', 0);
        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('subtasks', 0);
        $this->assertDatabaseCount('comments', 0);
    }

    private function databaseChecksums(): array
    {
        $tables = [
            'users',
            'groups',
            'group_user',
            'projects',
            'project_user',
            'containers',
            'tasks',
            'subtasks',
            'comments',
            'attachments',
            'personal_access_tokens',
        ];

        $checksums = [];

        foreach ($tables as $table) {
            $checksums[$table] = hash(
                'sha256',
                DB::table($table)
                    ->orderBy('id')
                    ->get()
                    ->toJson()
            );
        }

        return $checksums;
    }
}
