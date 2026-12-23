<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TaskLifecycleService
{
    /**
     * Aktualisiert die zeitabhängigen Statuswerte
     * ausschließlich innerhalb aktiver Projekte.
     */
    public function synchronizeStatuses(): array
    {
        // Einheitlicher Prüfzeitpunkt für alle Statusänderungen.
        $now = now();

        // Die Deadline hat Vorrang vor dem geplanten Start.
        $overdue = Task::inActiveProjects()
            ->whereIn('status', [
                Task::STATUS_OPEN,
                Task::STATUS_IN_PROGRESS,
            ])
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now)
            ->update([
                'status' => Task::STATUS_OVERDUE,
            ]);

        // Nach einer Deadline-Verlängerung oder Entfernung
        // kann die Aufgabe normal weiterbearbeitet werden.
        $resumed = Task::inActiveProjects()
            ->where('status', Task::STATUS_OVERDUE)
            ->where(function ($query) use ($now) {
                $query->whereNull('due_at')
                    ->orWhere('due_at', '>=', $now);
            })
            ->update([
                'status' => Task::STATUS_IN_PROGRESS,
            ]);

        // Aufgaben erst beim tatsächlichen Erreichen
        // ihres geplanten Startzeitpunkts beginnen.
        $started = Task::inActiveProjects()
            ->where('status', Task::STATUS_OPEN)
            ->whereNotNull('planned_start_at')
            ->where('planned_start_at', '<=', $now)
            ->where(function ($query) use ($now) {
                $query->whereNull('due_at')
                    ->orWhere('due_at', '>=', $now);
            })
            ->update([
                'status' => Task::STATUS_IN_PROGRESS,
            ]);

        return [
            'overdue' => $overdue,
            'resumed' => $resumed,
            'started' => $started,
        ];
    }

    /**
     * Ermittelt den zeitabhängigen Status einer einzelnen
     * Aufgabe, ohne selbst Datenbankänderungen auszuführen.
     */
    public function resolveStatus(
        Task $task,
        ?Carbon $now = null
    ): string {
        $now ??= now();

        // Bewusst beendete Aufgaben nicht automatisch öffnen.
        if (
            in_array($task->status, [
                Task::STATUS_COMPLETED,
                Task::STATUS_CANCELLED,
            ], true)
        ) {
            return $task->status;
        }

        if ($task->due_at && $task->due_at->lt($now)) {
            return Task::STATUS_OVERDUE;
        }

        if ($task->status === Task::STATUS_OVERDUE) {
            return Task::STATUS_IN_PROGRESS;
        }

        if (
            $task->status === Task::STATUS_OPEN
            && $task->planned_start_at
            && $task->planned_start_at->lte($now)
        ) {
            return Task::STATUS_IN_PROGRESS;
        }

        return $task->status;
    }

    /**
     * Verhindert einen bewussten Aufgabenabbruch
     * ohne nachvollziehbare Begründung.
     */
    public function validateCancellation(
        ?string $previousStatus,
        string $newStatus,
        ?string $reason
    ): void {
        if (
            $newStatus !== Task::STATUS_CANCELLED
            || $previousStatus === Task::STATUS_CANCELLED
        ) {
            return;
        }

        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([
                'cancellation_reason' => 'Bitte gib einen Grund für den Aufgabenabbruch an.',
            ]);
        }
    }

    /**
     * Dokumentiert einen bewussten Aufgabenabbruch.
     *
     * Muss innerhalb derselben Datenbanktransaktion wie
     * die zugehörige Statusänderung aufgerufen werden.
     */
    public function recordCancellation(
        Task $task,
        User $user,
        ?string $previousStatus,
        ?string $reason
    ): void {
        // Nur tatsächliche Übergänge zum Abbruchstatus
        // erzeugen einen neuen Historieneintrag.
        if (
            $task->status !== Task::STATUS_CANCELLED
            || $previousStatus === Task::STATUS_CANCELLED
        ) {
            return;
        }

        $this->validateCancellation(
            $previousStatus,
            $task->status,
            $reason
        );

        $comment = new Comment;

        $comment->user_id = $user->id;
        $comment->content = trim($reason ?? '');

        // Ausschließlich die interne Statuslogik darf
        // diesen geschützten Kommentartyp vergeben.
        $comment->type = Comment::TYPE_TASK_CANCELLED;

        $task->comments()->save($comment);
    }

    /**
     * Normalisiert Datumseingaben in der fachlichen Zeitzone
     * und speichert die tatsächlichen Zeitpunkte in UTC.
     */
    public function normalizeSchedule(
        array $data,
        ?Task $task = null
    ): array {
        $timezone = config('planner.timezone');

        $fields = [
            'planned_start_at' => 'planned_start_has_time',
            'due_at' => 'due_has_time',
        ];

        foreach ($fields as $field => $flag) {
            if (! array_key_exists($field, $data)) {
                // Eine Änderung der Uhrzeitoption benötigt
                // auch einen zugehörigen Datumswert.
                if (array_key_exists($flag, $data)) {
                    throw ValidationException::withMessages([
                        $field => 'Bitte gib das zugehörige Datum an.',
                    ]);
                }

                continue;
            }

            if ($data[$field] === null) {
                $data[$flag] = false;

                continue;
            }

            // ISO-Zeitstempel mit Offset korrekt interpretieren.
            $date = Carbon::parse($data[$field], $timezone)
                ->setTimezone($timezone);

            $hasTime = (bool) (
                $data[$flag]
                ?? $task?->{$flag}
                ?? false
            );

            if (! $hasTime) {
                $date = $field === 'due_at'
                    ? $date->endOfDay()
                    : $date->startOfDay();
            }

            $data[$field] = $date->utc();
            $data[$flag] = $hasTime;
        }

        return $data;
    }

    /**
     * Prüft die vollständige Zeitplanung einer Aufgabe.
     * Berücksichtigt auch bereits gespeicherte Datumswerte.
     */
    public function validateSchedule(Task $task): void
    {
        // Der geplante Start darf nicht hinter der eigenen
        // Aufgaben-Deadline liegen.
        if (
            $task->planned_start_at
            && $task->due_at
            && $task->planned_start_at->gt($task->due_at)
        ) {
            throw ValidationException::withMessages([
                'due_at' => 'Die Deadline darf nicht vor dem geplanten Start liegen.',
            ]);
        }

        // Einzelaufgaben benötigen keine Serienvalidierung.
        if ($task->recurrence === 'none') {
            return;
        }

        $timezone = config('planner.timezone');

        $anchor = (
            $task->planned_start_at
        ?? $task->created_at
        ?? now()
        )->copy()->setTimezone($timezone);

        // Das Serienende darf nicht vor dem ersten
        // vorgesehenen Aufgabentag liegen.
        if (
            $task->recurrence_ends_at
            && $task->recurrence_ends_at->toDateString()
            < $anchor->toDateString()
        ) {
            throw ValidationException::withMessages([
                'recurrence_ends_at' => 'Das Wiederholungsende darf nicht vor dem Serienstart liegen.',
            ]);
        }
    }

    /**
     * Startet die Verarbeitung geänderter Wiederholungsregeln
     * ab dem aktuellen Kalendertag.
     */
    public function synchronizeRecurrenceProgress(Task $task): void
    {
        // Nur Originalaufgaben steuern eine Wiederholungsserie.
        if ($task->recurrence_parent_id !== null) {
            return;
        }

        if ($task->recurrence === 'none') {
            $task->recurrence_processed_until = null;

            return;
        }

        $fields = [
            'recurrence',
            'recurrence_day_of_week',
            'recurrence_day_of_month',
            'recurrence_last_day_of_month',
            'planned_start_at',
            'planned_start_has_time',
        ];

        if ($task->exists && $task->isDirty($fields)) {
            // Neue Regeln nicht rückwirkend auf bereits
            // vergangene Kalendertage anwenden.
            $task->recurrence_processed_until = Carbon::today(
                config('planner.timezone')
            );
        }
    }

    /**
     * Überspringt vergangene Wiederholungstage bei der
     * bewussten Reaktivierung eines Projekts.
     *
     * Muss innerhalb einer Transaktion mit gesperrtem
     * Projektdatensatz aufgerufen werden.
     */
    public function resumeProjectRecurrences(Project $project): void
    {
        $today = Carbon::today(
            config('planner.timezone')
        )->toDateString();

        Task::whereHas('container', function ($query) use ($project) {
            $query->where('project_id', $project->id);
        })
            ->whereNull('recurrence_parent_id')
            ->whereIn('recurrence', [
                'daily',
                'weekly',
                'monthly',
            ])
            ->where(function ($query) use ($today) {
                $query->whereNull('recurrence_processed_until')
                    ->orWhere('recurrence_processed_until', '<', $today);
            })
            ->update([
                'recurrence_processed_until' => $today,
            ]);
    }
}
