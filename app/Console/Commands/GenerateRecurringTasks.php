<?php

namespace App\Console\Commands;

use App\Models\Container;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskLifecycleService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GenerateRecurringTasks extends Command
{
    protected $signature = 'tasks:generate-recurring';

    protected $description =
        'Erstellt fehlende Wiederholungsinstanzen aktiver Projekte';

    // Begrenzt die Arbeit pro Serie und Scheduler-Durchlauf.
    private const MAX_DAYS_PER_RUN = 31;

    /**
     * Verarbeitet fällige Wiederholungsserien einschließlich
     * verpasster Tage nach einem Serverausfall.
     */
    public function handle(TaskLifecycleService $lifecycle): int
    {
        $timezone = config('planner.timezone');
        $today = Carbon::today($timezone);
        $count = 0;

        Task::inActiveProjects()
            ->whereIn('recurrence', [
                'daily',
                'weekly',
                'monthly',
            ])
            ->whereNull('recurrence_parent_id')
            ->where(function ($query) use ($today) {
                $query->whereNull('recurrence_processed_until')
                    ->orWhere(
                        'recurrence_processed_until',
                        '<',
                        $today->toDateString()
                    );
            })
            ->chunkById(100, function (Collection $originals) use ($today, $timezone, $lifecycle, &$count) {
                /** @var Task $original */
                foreach ($originals as $original) {
                    $count += $this->processSeries(
                        $original,
                        $today,
                        $timezone,
                        $lifecycle
                    );
                }
            });

        if ($count > 0) {
            $this->info(
                "$count wiederkehrende Aufgaben wurden erstellt."
            );
        }

        return self::SUCCESS;
    }

    /**
     * Verarbeitet einen begrenzten Zeitraum einer Serie.
     * Aufgaben und Fortschritt werden atomar gespeichert.
     */
    private function processSeries(
        Task $candidate,
        Carbon $today,
        string $timezone,
        TaskLifecycleService $lifecycle
    ): int {
        return DB::transaction(function () use ($candidate, $today, $timezone, $lifecycle) {
            // Projekt zuerst sperren, damit eine Archivierung
            // nicht gleichzeitig mit der Generierung erfolgt.
            $project = Project::query()
                ->lockForUpdate()
                ->find($candidate->container?->project_id);

            if (
                ! $project
                || $project->is_archived
                || $project->is_template
                || $project->completed_at !== null
            ) {
                return 0;
            }

            // Anschließend den aktuellen Serienstand sperren.
            $original = Task::inActiveProjects()
                ->whereNull('recurrence_parent_id')
                ->whereIn('recurrence', [
                    'daily',
                    'weekly',
                    'monthly',
                ])
                ->lockForUpdate()
                ->find($candidate->id);

            if (
                ! $original
                || (int) $original->container->project_id
                !== (int) $project->id
            ) {
                return 0;
            }

            $anchor = (
                $original->planned_start_at
            ?? $original->created_at
            )->copy()->setTimezone($timezone);

            // Das Original zählt bereits als erste Instanz.
            $day = $anchor->copy()
                ->startOfDay()
                ->addDay();

            // Bereits geprüfte Tage nicht erneut verarbeiten.
            if ($original->recurrence_processed_until) {
                $nextDay = Carbon::parse(
                    $original->recurrence_processed_until
                        ->toDateString(),
                    $timezone
                )->startOfDay()->addDay();

                if ($nextDay->gt($day)) {
                    $day = $nextDay;
                }
            }

            $end = $today->copy();

            // Das Serienende gilt einschließlich dieses Tages.
            if ($original->recurrence_ends_at) {
                $seriesEnd = Carbon::parse(
                    $original->recurrence_ends_at->toDateString(),
                    $timezone
                )->startOfDay();

                if ($seriesEnd->lt($end)) {
                    $end = $seriesEnd;
                }
            }

            $count = 0;
            $processedDays = 0;

            while (
                $day->lte($end)
                && $processedDays < self::MAX_DAYS_PER_RUN
            ) {
                if ($this->matchesDay($original, $day, $anchor)) {
                    if (
                        $this->createOccurrence(
                            $original,
                            $anchor,
                            $day,
                            $timezone,
                            $lifecycle
                        )
                    ) {
                        $count++;
                    }
                }

                // Auch Tage ohne Wiederholung gelten als geprüft.
                $original->recurrence_processed_until = $day->copy();

                $day->addDay();
                $processedDays++;
            }

            if ($processedDays > 0) {
                $original->saveQuietly();
            }

            return $count;
        }, 3);
    }

    /**
     * Erstellt eine einzelne Instanz, sofern diese für
     * den vorgesehenen Kalendertag noch nicht existiert.
     */
    private function createOccurrence(
        Task $original,
        Carbon $anchor,
        Carbon $day,
        string $timezone,
        TaskLifecycleService $lifecycle
    ): bool {
        // Prüft den Kalendertag unabhängig vom gespeicherten
        // Datumsformat des verwendeten Datenbanksystems.
        $exists = Task::where(
            'recurrence_parent_id',
            $original->id
        )->whereDate(
            'recurrence_occurrence_date',
            $day->toDateString()
        )->exists();

        if ($exists) {
            return false;
        }

        // Verwendet nach Möglichkeit die ursprüngliche Spalte.
        $container = Container::where(
            'project_id',
            $original->container->project_id
        )->find(
            $original->original_container_id
            ?? $original->container_id
        );

        $container ??= $original->container;

        $start = $day->copy()->startOfDay();

        if ($original->planned_start_has_time) {
            $start->setTime(
                $anchor->hour,
                $anchor->minute,
                $anchor->second
            );
        }

        $due = $this->resolveDueDate(
            $original,
            $anchor,
            $day,
            $timezone
        );

        $task = new Task([
            'container_id' => $container->id,
            'original_container_id' => $container->id,
            'title' => $original->title,
            'description' => $original->description,
            'assigned_user_id' => $original->assigned_user_id,
            'status' => Task::STATUS_OPEN,
            'is_ready' => false,
            'planned_start_at' => $start->utc(),
            'planned_start_has_time' => $original->planned_start_has_time,
            'due_at' => $due?->utc(),
            'due_has_time' => $due !== null
                && $original->due_has_time,
            'position' => $original->position,
            'recurrence' => $original->recurrence,
            'recurrence_parent_id' => $original->id,
            'recurrence_occurrence_date' => $day->toDateString(),
            'recurrence_day_of_week' => $original->recurrence_day_of_week,
            'recurrence_day_of_month' => $original->recurrence_day_of_month,
            'recurrence_last_day_of_month' => $original->recurrence_last_day_of_month,
            'recurrence_ends_at' => $original->recurrence_ends_at,
        ]);

        // Nachgeholte Aufgaben erhalten unmittelbar
        // ihren tatsächlich zutreffenden Zeitstatus.
        $task->status = $lifecycle->resolveStatus($task);

        $task->save();

        // Übernimmt die Checkliste, aber nicht deren
        // bisherigen Bearbeitungsfortschritt.
        foreach ($original->subtasks as $subtask) {
            $task->subtasks()->create([
                'title' => $subtask->title,
                'position' => $subtask->position,
                'is_completed' => false,
            ]);
        }

        return true;
    }

    /**
     * Prüft den vorgesehenen Wiederholungstag.
     */
    private function matchesDay(
        Task $original,
        Carbon $day,
        Carbon $anchor
    ): bool {
        return match ($original->recurrence) {
            'daily' => true,

            'weekly' => $day->dayOfWeekIso === (int) (
                $original->recurrence_day_of_week
                ?? $anchor->dayOfWeekIso
            ),

            'monthly' => $original->recurrence_last_day_of_month
                ? $day->day === $day->daysInMonth
                : $day->day === (int) (
                    $original->recurrence_day_of_month
                    ?? $anchor->day
                ),

            default => false,
        };
    }

    /**
     * Überträgt den ursprünglichen Kalenderabstand
     * zwischen Start und Deadline auf die neue Instanz.
     */
    private function resolveDueDate(
        Task $original,
        Carbon $anchor,
        Carbon $day,
        string $timezone
    ): ?Carbon {
        if (! $original->due_at) {
            return null;
        }

        $originalDue = $original->due_at
            ->copy()
            ->setTimezone($timezone);

        // Kalendertage statt fester 24-Stunden-Intervalle
        // berücksichtigen Sommer- und Winterzeit.
        $dayOffset = (int) $anchor->copy()
            ->startOfDay()
            ->diffInDays(
                $originalDue->copy()->startOfDay()
            );

        $due = $day->copy()->addDays($dayOffset);

        if (! $original->due_has_time) {
            return $due->endOfDay();
        }

        return $due->setTime(
            $originalDue->hour,
            $originalDue->minute,
            $originalDue->second
        );
    }
}
