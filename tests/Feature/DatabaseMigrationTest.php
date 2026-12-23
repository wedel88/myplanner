<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_uses_isolated_sqlite_connection(): void
    {
        $this->assertSame(
            'sqlite',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            DB::connection()->getDatabaseName()
        );
    }

    public function test_all_required_tables_exist(): void
    {
        $tables = [
            'migrations',
            'users',
            'password_reset_tokens',
            'sessions',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'failed_jobs',
            'personal_access_tokens',
            'groups',
            'group_user',
            'projects',
            'project_user',
            'containers',
            'tasks',
            'subtasks',
            'comments',
            'attachments',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing database table: {$table}"
            );
        }
    }

    public function test_all_consolidated_migrations_have_run(): void
    {
        $this->assertDatabaseCount('migrations', 14);
    }

    public function test_project_has_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns('projects', [
                'id',
                'name',
                'description',
                'user_id',
                'group_id',
                'sort_order',
                'is_archived',
                'is_template',
                'due_at',
                'created_at',
                'updated_at',
            ])
        );
    }

    public function test_task_has_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns('tasks', [
                'id',
                'container_id',
                'original_container_id',
                'title',
                'description',
                'status',
                'is_ready',
                'assigned_user_id',
                'position',
                'planned_start_at',
                'planned_start_has_time',
                'due_has_time',
                'recurrence_ends_at',
                'recurrence_occurrence_date',
                'recurrence_last_day_of_month',
                'recurrence_processed_until',
                'due_at',
                'recurrence',
                'recurrence_parent_id',
                'recurrence_day_of_week',
                'recurrence_day_of_month',
                'created_at',
                'updated_at',
            ])
        );
    }

    public function test_attachment_has_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns('attachments', [
                'id',
                'task_id',
                'project_id',
                'comment_id',
                'user_id',
                'file_name',
                'file_path',
                'created_at',
                'updated_at',
            ])
        );
    }

    public function test_api_tokens_have_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns('personal_access_tokens', [
                'id',
                'tokenable_type',
                'tokenable_id',
                'name',
                'token',
                'abilities',
                'last_used_at',
                'expires_at',
                'created_at',
                'updated_at',
            ])
        );
    }

    public function test_database_does_not_contain_demo_data_by_default(): void
    {
        foreach ([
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
        ] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
