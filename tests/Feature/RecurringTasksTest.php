<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskLifecycleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecurringTasksTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        config(['planner.timezone' => 'Europe/Berlin']);

        $this->setCurrentDate('2026-12-23');

        $owner = User::factory()->create();

        $this->project = Project::create([
            'name' => 'Wiederholungstest',
            'user_id' => $owner->id,
        ]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    // Simuliert einen bestimmten lokalen Kalendertag.
    private function setCurrentDate(string $date): void
    {
        $this->travelTo(
            Carbon::parse(
                "$date 12:00:00",
                'Europe/Berlin'
            )->utc()
        );
    }

    // Erstellt eine Originalaufgabe als Ausgangspunkt einer Serie.
    private function createSeries(
        string $startDate,
        array $attributes = []
    ): Task {
        $container = $this->project->containers()->create([
            'name' => 'Wiederkehrende Aufgaben',
            'position' => 0,
        ]);

        return $container->tasks()->create(array_merge([
            'title' => 'Wiederkehrende Testaufgabe',
            'status' => Task::STATUS_OPEN,
            'recurrence' => 'daily',
            'planned_start_at' => Carbon::parse(
                $startDate,
                'Europe/Berlin'
            )->startOfDay()->utc(),
            'planned_start_has_time' => false,
        ], $attributes));
    }

    // Führt den echten Wiederholungsbefehl aus.
    private function generateOccurrences(int $runs = 1): void
    {
        for ($i = 0; $i < $runs; $i++) {
            $this->artisan('tasks:generate-recurring')
                ->assertExitCode(0);
        }
    }

    // Liefert die erzeugten Kalendertage in chronologischer Reihenfolge.
    // Liefert die erzeugten Kalendertage in chronologischer Reihenfolge.
    private function occurrenceDates(Task $original): array
    {
        /** @var Collection<int, Task> $tasks */
        $tasks = Task::where('recurrence_parent_id', $original->id)
            ->orderBy('recurrence_occurrence_date')
            ->get();

        return $tasks
            ->map(
                fn (Task $task) => $task->recurrence_occurrence_date->toDateString()
            )
            ->all();
    }

    // Das Original zählt bereits als erste Wiederholungsinstanz.
    public function test_original_is_not_duplicated_on_start_day(): void
    {
        $original = $this->createSeries('2026-12-23');

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));
    }

    // Zukünftige Serien dürfen noch keine Instanzen erzeugen.
    public function test_future_series_does_not_generate_tasks(): void
    {
        $original = $this->createSeries('2026-12-25');

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));
    }

    // Nach einem Serverstillstand werden fehlende Tage nachgeholt.
    public function test_daily_series_catches_up_after_server_downtime(): void
    {
        $original = $this->createSeries('2026-12-19');

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-20',
            '2026-12-21',
            '2026-12-22',
            '2026-12-23',
        ], $this->occurrenceDates($original));

        $this->assertSame(
            '2026-12-23',
            $original->fresh()
                ->recurrence_processed_until
                ->toDateString()
        );
    }

    // Wiederholte Scheduler-Aufrufe erzeugen keine Duplikate.
    public function test_repeated_generation_is_idempotent(): void
    {
        $original = $this->createSeries('2026-12-20');

        $this->generateOccurrences(3);

        $this->assertSame([
            '2026-12-21',
            '2026-12-22',
            '2026-12-23',
        ], $this->occurrenceDates($original));

        $this->assertDatabaseCount('tasks', 4);
    }

    // Bereits erzeugte Instanzen werden nicht erneut als Serien verarbeitet.
    public function test_generated_tasks_do_not_create_child_series(): void
    {
        $original = $this->createSeries('2026-12-21');

        $this->generateOccurrences();

        $this->setCurrentDate('2026-12-24');

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-22',
            '2026-12-23',
            '2026-12-24',
        ], $this->occurrenceDates($original));

        $this->assertDatabaseCount('tasks', 4);
    }

    // Wöchentliche Serien berücksichtigen den ISO-Wochentag.
    public function test_weekly_series_uses_selected_weekday(): void
    {
        $original = $this->createSeries('2026-12-07', [
            'recurrence' => 'weekly',
            'recurrence_day_of_week' => 1,
        ]);

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-14',
            '2026-12-21',
        ], $this->occurrenceDates($original));
    }

    // Ein fester 31. überspringt Monate ohne diesen Kalendertag.
    public function test_fixed_monthly_day_skips_short_months(): void
    {
        $this->setCurrentDate('2027-03-31');

        $original = $this->createSeries('2027-01-31', [
            'recurrence' => 'monthly',
            'recurrence_day_of_month' => 31,
        ]);

        $this->generateOccurrences(3);

        $this->assertSame([
            '2027-03-31',
        ], $this->occurrenceDates($original));
    }

    // Die Monatsende-Regel berücksichtigt unterschiedliche Monatslängen.
    public function test_month_end_series_uses_actual_last_day(): void
    {
        $this->setCurrentDate('2027-04-30');

        $original = $this->createSeries('2027-01-31', [
            'recurrence' => 'monthly',
            'recurrence_last_day_of_month' => true,
        ]);

        $this->generateOccurrences(4);

        $this->assertSame([
            '2027-02-28',
            '2027-03-31',
            '2027-04-30',
        ], $this->occurrenceDates($original));
    }

    // Auch der 29. Februar eines Schaltjahres wird berücksichtigt.
    public function test_month_end_series_supports_leap_years(): void
    {
        $this->setCurrentDate('2028-03-31');

        $original = $this->createSeries('2028-01-31', [
            'recurrence' => 'monthly',
            'recurrence_last_day_of_month' => true,
        ]);

        $this->generateOccurrences(3);

        $this->assertSame([
            '2028-02-29',
            '2028-03-31',
        ], $this->occurrenceDates($original));
    }

    // Das Serienende gilt einschließlich des angegebenen Tages.
    public function test_series_end_is_inclusive(): void
    {
        $original = $this->createSeries('2026-12-18', [
            'recurrence_ends_at' => '2026-12-21',
        ]);

        $this->generateOccurrences(2);

        $this->assertSame([
            '2026-12-19',
            '2026-12-20',
            '2026-12-21',
        ], $this->occurrenceDates($original));
    }

    // Ein langer Serverstillstand wird in begrenzten Durchläufen aufgeholt.
    public function test_long_downtime_is_processed_in_batches(): void
    {
        $this->setCurrentDate('2027-03-01');

        $original = $this->createSeries('2027-01-01');

        $this->generateOccurrences();

        $this->assertCount(
            31,
            $this->occurrenceDates($original)
        );

        $this->generateOccurrences();

        $this->assertCount(
            59,
            $this->occurrenceDates($original)
        );

        $this->generateOccurrences();

        $this->assertCount(
            59,
            $this->occurrenceDates($original)
        );
    }

    // Archivierte Projekte erzeugen keine Wiederholungen.
    public function test_archived_project_does_not_generate_tasks(): void
    {
        $original = $this->createSeries('2026-12-20');

        $this->project->forceFill([
            'is_archived' => true,
        ])->save();

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));
    }

    // Projektvorlagen sind keine aktiven Wiederholungsserien.
    public function test_template_does_not_generate_tasks(): void
    {
        $original = $this->createSeries('2026-12-20');

        $this->project->forceFill([
            'is_template' => true,
        ])->save();

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));
    }

    // Abgeschlossene Projekte erzeugen keine neuen Aufgaben.
    public function test_completed_project_does_not_generate_tasks(): void
    {
        $original = $this->createSeries('2026-12-20');

        $this->project->forceFill([
            'completed_at' => now(),
        ])->save();

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));
    }

    // Eine bewusste Reaktivierung holt keine pausierten Tage nach.
    public function test_project_reactivation_skips_paused_days(): void
    {
        $original = $this->createSeries('2026-12-18');

        $this->project->forceFill([
            'is_archived' => true,
        ])->save();

        $this->generateOccurrences();

        DB::transaction(function () {
            $project = Project::query()
                ->lockForUpdate()
                ->findOrFail($this->project->id);

            $project->forceFill([
                'is_archived' => false,
            ])->save();

            app(TaskLifecycleService::class)
                ->resumeProjectRecurrences($project);
        });

        $this->setCurrentDate('2026-12-24');

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-24',
        ], $this->occurrenceDates($original));
    }

    // Eine abgelaufene Projekt-Deadline beendet keine Serie.
    public function test_project_deadline_does_not_stop_recurrence(): void
    {
        $original = $this->createSeries('2026-12-21');

        $this->project->forceFill([
            'due_at' => now()->subDay(),
        ])->save();

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-22',
            '2026-12-23',
        ], $this->occurrenceDates($original));
    }

    // Nachgeholte Aufgaben erhalten ihre ursprünglichen Termine.
    public function test_occurrences_preserve_schedule_and_deadline_offset(): void
    {
        $original = $this->createSeries('2026-12-21', [
            'planned_start_at' => Carbon::parse(
                '2026-12-21 09:00:00',
                'Europe/Berlin'
            )->utc(),
            'planned_start_has_time' => true,
            'due_at' => Carbon::parse(
                '2026-12-22 17:00:00',
                'Europe/Berlin'
            )->utc(),
            'due_has_time' => true,
        ]);

        $this->generateOccurrences();

        $occurrence = Task::where(
            'recurrence_parent_id',
            $original->id
        )->whereDate(
            'recurrence_occurrence_date',
            '2026-12-22'
        )->sole();

        $this->assertSame(
            '2026-12-22 08:00:00',
            $occurrence->planned_start_at->toDateTimeString()
        );

        $this->assertSame(
            '2026-12-23 16:00:00',
            $occurrence->due_at->toDateTimeString()
        );
    }

    // Die lokale Uhrzeit bleibt beim Wechsel zur Sommerzeit erhalten.
    public function test_recurrence_preserves_local_time_across_dst(): void
    {
        $this->setCurrentDate('2027-03-29');

        $original = $this->createSeries('2027-03-27', [
            'planned_start_at' => Carbon::parse(
                '2027-03-27 09:00:00',
                'Europe/Berlin'
            )->utc(),
            'planned_start_has_time' => true,
        ]);

        $this->generateOccurrences();

        $occurrence = Task::where(
            'recurrence_parent_id',
            $original->id
        )->whereDate(
            'recurrence_occurrence_date',
            '2027-03-28'
        )->sole();

        $this->assertSame(
            '2027-03-28 07:00:00',
            $occurrence->planned_start_at->toDateTimeString()
        );

        $this->assertSame(
            '09:00',
            $occurrence->planned_start_at
                ->copy()
                ->setTimezone('Europe/Berlin')
                ->format('H:i')
        );
    }

    // Nachgeholte Aufgaben können unmittelbar in Verzug sein.
    public function test_missed_occurrence_receives_overdue_status(): void
    {
        $original = $this->createSeries('2026-12-20', [
            'due_at' => Carbon::parse(
                '2026-12-20 23:59:59',
                'Europe/Berlin'
            )->utc(),
        ]);

        $this->generateOccurrences();

        $occurrence = Task::where(
            'recurrence_parent_id',
            $original->id
        )->whereDate(
            'recurrence_occurrence_date',
            '2026-12-21'
        )->sole();

        $this->assertSame(
            Task::STATUS_OVERDUE,
            $occurrence->status
        );
    }

    // Checklisten werden übernommen, aber nicht ihr Bearbeitungsfortschritt.
    public function test_subtasks_are_copied_without_completion_state(): void
    {
        $original = $this->createSeries('2026-12-22');

        $original->subtasks()->create([
            'title' => 'Checkliste prüfen',
            'position' => 0,
            'is_completed' => true,
        ]);

        $this->generateOccurrences();

        $occurrence = Task::where(
            'recurrence_parent_id',
            $original->id
        )->sole();

        $subtask = $occurrence->subtasks()->sole();

        $this->assertSame(
            'Checkliste prüfen',
            $subtask->title
        );

        $this->assertFalse((bool) $subtask->is_completed);
    }

    // Geänderte Wiederholungsregeln gelten nicht rückwirkend.
    public function test_changed_recurrence_resets_processing_cursor(): void
    {
        $original = $this->createSeries('2026-12-15');

        $original->recurrence = 'weekly';
        $original->recurrence_day_of_week = 4;

        app(TaskLifecycleService::class)
            ->synchronizeRecurrenceProgress($original);

        $original->save();

        $this->assertSame(
            '2026-12-23',
            $original->fresh()
                ->recurrence_processed_until
                ->toDateString()
        );

        $this->generateOccurrences();

        $this->assertSame([], $this->occurrenceDates($original));

        $this->setCurrentDate('2026-12-24');

        $this->generateOccurrences();

        $this->assertSame([
            '2026-12-24',
        ], $this->occurrenceDates($original));
    }
}
