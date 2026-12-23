<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private TaskLifecycleService $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();

        config(['planner.timezone' => 'Europe/Berlin']);

        // Fester Prüfzeitpunkt für reproduzierbare Zeitvergleiche.
        $this->travelTo(
            now()->setDate(2026, 12, 23)->setTime(12, 0)
        );

        $this->owner = User::factory()->create();

        $this->project = Project::create([
            'name' => 'Lifecycle-Testprojekt',
            'user_id' => $this->owner->id,
        ]);

        $this->lifecycle = app(TaskLifecycleService::class);
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    // Erstellt eine Aufgabe innerhalb des gewünschten Projektzustands.
    private function createTask(
        array $attributes = [],
        array $projectAttributes = []
    ): Task {
        $project = $this->project;

        if ($projectAttributes !== []) {
            $project = Project::create([
                'name' => 'Weiteres Testprojekt',
                'user_id' => $this->owner->id,
            ]);

            $project->forceFill($projectAttributes)->save();
        }

        $container = $project->containers()->create([
            'name' => 'Aufgaben',
            'position' => 0,
        ]);

        return $container->tasks()->create(array_merge([
            'title' => 'Testaufgabe',
            'status' => Task::STATUS_OPEN,
        ], $attributes));
    }

    // Aufgaben ohne Zeitplanung bleiben unverändert.
    public function test_task_without_schedule_remains_open(): void
    {
        $task = $this->createTask();

        $this->lifecycle->synchronizeStatuses();

        $this->assertSame(
            Task::STATUS_OPEN,
            $task->fresh()->status
        );
    }

    // Der geplante Start darf nicht vorzeitig ausgelöst werden.
    public function test_future_task_remains_open(): void
    {
        $task = $this->createTask([
            'planned_start_at' => now()->addMinute(),
        ]);

        $this->lifecycle->synchronizeStatuses();

        $this->assertSame(
            Task::STATUS_OPEN,
            $task->fresh()->status
        );
    }

    // Der automatische Start erfolgt beim exakten Zeitpunkt.
    public function test_task_starts_at_scheduled_time(): void
    {
        $task = $this->createTask([
            'planned_start_at' => now()->addMinute(),
        ]);

        $this->travel(1)->minutes();

        $result = $this->lifecycle->synchronizeStatuses();

        $this->assertSame(1, $result['started']);

        $this->assertSame(
            Task::STATUS_IN_PROGRESS,
            $task->fresh()->status
        );
    }

    // Offene und laufende Aufgaben können in Verzug geraten.
    public function test_expired_tasks_become_overdue(): void
    {
        foreach ([
            Task::STATUS_OPEN,
            Task::STATUS_IN_PROGRESS,
        ] as $status) {
            $task = $this->createTask([
                'status' => $status,
                'due_at' => now()->subMinute(),
            ]);

            $this->lifecycle->synchronizeStatuses();

            $this->assertSame(
                Task::STATUS_OVERDUE,
                $task->fresh()->status
            );
        }
    }

    // Eine überschrittene Deadline hat Vorrang vor dem Start.
    public function test_deadline_has_priority_over_start(): void
    {
        $task = $this->createTask([
            'planned_start_at' => now()->subDays(2),
            'due_at' => now()->subDay(),
        ]);

        $result = $this->lifecycle->synchronizeStatuses();

        $this->assertSame(1, $result['overdue']);
        $this->assertSame(0, $result['started']);

        $this->assertSame(
            Task::STATUS_OVERDUE,
            $task->fresh()->status
        );
    }

    // Die Deadline gilt bis einschließlich ihres Zeitpunkts.
    public function test_task_is_not_overdue_at_exact_deadline(): void
    {
        $task = $this->createTask([
            'due_at' => now(),
        ]);

        $this->lifecycle->synchronizeStatuses();

        $this->assertSame(
            Task::STATUS_OPEN,
            $task->fresh()->status
        );

        $this->travel(1)->seconds();

        $this->lifecycle->synchronizeStatuses();

        $this->assertSame(
            Task::STATUS_OVERDUE,
            $task->fresh()->status
        );
    }

    // Eine verlängerte Deadline ermöglicht die Weiterbearbeitung.
    public function test_overdue_task_resumes_after_deadline_extension(): void
    {
        $task = $this->createTask([
            'status' => Task::STATUS_OVERDUE,
            'due_at' => now()->addDay(),
        ]);

        $result = $this->lifecycle->synchronizeStatuses();

        $this->assertSame(1, $result['resumed']);

        $this->assertSame(
            Task::STATUS_IN_PROGRESS,
            $task->fresh()->status
        );
    }

    // Auch das Entfernen einer Deadline beendet den Verzug.
    public function test_overdue_task_resumes_without_deadline(): void
    {
        $task = $this->createTask([
            'status' => Task::STATUS_OVERDUE,
            'due_at' => null,
        ]);

        $this->lifecycle->synchronizeStatuses();

        $this->assertSame(
            Task::STATUS_IN_PROGRESS,
            $task->fresh()->status
        );
    }

    // Bewusst beendete Aufgaben bleiben unverändert.
    public function test_terminal_statuses_are_preserved(): void
    {
        foreach ([
            Task::STATUS_COMPLETED,
            Task::STATUS_CANCELLED,
        ] as $status) {
            $task = $this->createTask([
                'status' => $status,
                'planned_start_at' => now()->subDays(2),
                'due_at' => now()->subDay(),
            ]);

            $this->lifecycle->synchronizeStatuses();

            $this->assertSame(
                $status,
                $task->fresh()->status
            );
        }
    }

    // Inaktive Projekte dürfen nicht automatisch verändert werden.
    public function test_inactive_projects_are_excluded(): void
    {
        foreach ([
            ['is_archived' => true],
            ['is_template' => true],
            ['completed_at' => now()],
        ] as $projectAttributes) {
            $task = $this->createTask([
                'due_at' => now()->subDay(),
            ], $projectAttributes);

            $this->lifecycle->synchronizeStatuses();

            $this->assertSame(
                Task::STATUS_OPEN,
                $task->fresh()->status
            );
        }
    }

    // Das Lesen einer Aufgabe verändert ihren Datenbankstatus nicht.
    public function test_reading_task_does_not_change_status(): void
    {
        $task = $this->createTask([
            'due_at' => now()->subDay(),
        ]);

        $this->assertSame(
            Task::STATUS_OPEN,
            $task->fresh()->status
        );

        $this->assertSame(
            Task::STATUS_OVERDUE,
            $this->lifecycle->resolveStatus($task)
        );

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => Task::STATUS_OPEN,
        ]);
    }

    // Reine Datumswerte umfassen den gesamten lokalen Kalendertag.
    public function test_date_only_schedule_is_normalized_to_utc(): void
    {
        $data = $this->lifecycle->normalizeSchedule([
            'planned_start_at' => '2026-12-23',
            'due_at' => '2026-12-23',
        ]);

        $this->assertSame(
            '2026-12-22 23:00:00',
            $data['planned_start_at']->toDateTimeString()
        );

        $this->assertSame(
            '2026-12-23 22:59:59',
            $data['due_at']->toDateTimeString()
        );

        $this->assertFalse($data['planned_start_has_time']);
        $this->assertFalse($data['due_has_time']);
    }

    // Konkrete Uhrzeiten werden unter Berücksichtigung der Sommerzeit gespeichert.
    public function test_exact_schedule_respects_summer_time(): void
    {
        $data = $this->lifecycle->normalizeSchedule([
            'planned_start_at' => '2026-07-15 09:30:00',
            'planned_start_has_time' => true,
            'due_at' => '2026-07-15 17:00:00',
            'due_has_time' => true,
        ]);

        $this->assertSame(
            '2026-07-15 07:30:00',
            $data['planned_start_at']->toDateTimeString()
        );

        $this->assertSame(
            '2026-07-15 15:00:00',
            $data['due_at']->toDateTimeString()
        );

        $this->assertTrue($data['planned_start_has_time']);
        $this->assertTrue($data['due_has_time']);
    }

    // Entfernte Datumswerte dürfen keine Uhrzeitoption behalten.
    public function test_removing_dates_resets_time_flags(): void
    {
        $data = $this->lifecycle->normalizeSchedule([
            'planned_start_at' => null,
            'planned_start_has_time' => true,
            'due_at' => null,
            'due_has_time' => true,
        ]);

        $this->assertNull($data['planned_start_at']);
        $this->assertNull($data['due_at']);
        $this->assertFalse($data['planned_start_has_time']);
        $this->assertFalse($data['due_has_time']);
    }

    // Eine Uhrzeitoption ohne zugehöriges Datum ist ungültig.
    public function test_time_flag_requires_date(): void
    {
        $this->expectException(ValidationException::class);

        $this->lifecycle->normalizeSchedule([
            'due_has_time' => true,
        ]);
    }

    // Die eigene Deadline darf nicht vor dem geplanten Start liegen.
    public function test_deadline_before_start_is_rejected(): void
    {
        $task = new Task([
            'planned_start_at' => now()->addDays(2),
            'due_at' => now()->addDay(),
        ]);

        $this->expectException(ValidationException::class);

        $this->lifecycle->validateSchedule($task);
    }

    // Projekt- und Aufgaben-Deadlines bleiben unabhängig.
    public function test_task_deadline_can_exceed_project_deadline(): void
    {
        $this->project->forceFill([
            'due_at' => now()->addDay(),
        ])->save();

        $task = $this->createTask([
            'due_at' => now()->addDays(5),
        ]);

        $this->lifecycle->validateSchedule($task);

        $this->assertTrue(
            $task->fresh()->due_at->gt(
                $this->project->fresh()->due_at
            )
        );
    }

    // Das Serienende darf nicht vor dem Serienstart liegen.
    public function test_recurrence_end_before_start_is_rejected(): void
    {
        $task = new Task([
            'recurrence' => 'daily',
            'planned_start_at' => now()->addDays(5),
            'recurrence_ends_at' => now()->addDay(),
        ]);

        $this->expectException(ValidationException::class);

        $this->lifecycle->validateSchedule($task);
    }

    // Ein Aufgabenabbruch ohne Begründung wird abgelehnt.
    public function test_cancellation_requires_reason(): void
    {
        $this->expectException(ValidationException::class);

        $this->lifecycle->validateCancellation(
            Task::STATUS_OPEN,
            Task::STATUS_CANCELLED,
            null
        );
    }

    // Leerzeichen gelten nicht als nachvollziehbare Begründung.
    public function test_whitespace_cancellation_reason_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->lifecycle->validateCancellation(
            Task::STATUS_OPEN,
            Task::STATUS_CANCELLED,
            '   '
        );
    }

    // Ein bewusster Abbruch erzeugt einen geschützten Historieneintrag.
    public function test_cancellation_creates_protected_comment(): void
    {
        $task = $this->createTask([
            'status' => Task::STATUS_CANCELLED,
        ]);

        $this->lifecycle->recordCancellation(
            $task,
            $this->owner,
            Task::STATUS_OPEN,
            '  Aufgabe wird nicht mehr benötigt.  '
        );

        $comment = $task->comments()->sole();

        $this->assertSame(
            Comment::TYPE_TASK_CANCELLED,
            $comment->type
        );

        $this->assertSame(
            'Aufgabe wird nicht mehr benötigt.',
            $comment->content
        );

        $this->assertEquals(
            $this->owner->id,
            $comment->user_id
        );

        $this->assertTrue($comment->isProtected());
    }

    // Das Bearbeiten einer abgebrochenen Aufgabe erzeugt keinen weiteren Abbruch.
    public function test_existing_cancellation_does_not_create_duplicate_comment(): void
    {
        $task = $this->createTask([
            'status' => Task::STATUS_CANCELLED,
        ]);

        $this->lifecycle->recordCancellation(
            $task,
            $this->owner,
            Task::STATUS_OPEN,
            'Nicht mehr erforderlich.'
        );

        $this->lifecycle->recordCancellation(
            $task,
            $this->owner,
            Task::STATUS_CANCELLED,
            null
        );

        $this->assertSame(1, $task->comments()->count());
    }
}
