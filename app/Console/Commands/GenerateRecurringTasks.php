<?php

namespace App\Console\Commands;

use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateRecurringTasks extends Command
{
    protected $signature = 'tasks:generate-recurring';

    protected $description = 'Generiert wiederkehrende Aufgaben strikt in der Ursprungsspalte des allerersten Originals';

    public function handle()
    {
        $count = 0;
        $today = Carbon::today();

        // 1. Hole NUR das echte Original (recurrence_parent_id ist NULL)
        $recurringTasks = Task::where('recurrence', '!=', 'none')
            ->whereNull('recurrence_parent_id')
            ->get();

        foreach ($recurringTasks as $originalTask) {
            $startDate = Carbon::parse($originalTask->created_at)->startOfDay();
            $endDate = $originalTask->due_at ? Carbon::parse($originalTask->due_at)->endOfDay() : $today->copy();

            $currentDate = $startDate->copy();
            $upperLimit = $today->lessThanOrEqualTo($endDate) ? $today->copy() : $endDate->copy();

            while ($currentDate->lessThanOrEqualTo($upperLimit)) {

                // Wochentag / Monatstag prüfen
                $matchesDay = true;

                if ($originalTask->recurrence === 'weekly' && $originalTask->recurrence_day_of_week !== null) {
                    $matchesDay = ((int) $currentDate->dayOfWeekIso === (int) $originalTask->recurrence_day_of_week);
                } elseif ($originalTask->recurrence === 'monthly' && $originalTask->recurrence_day_of_month !== null) {
                    $matchesDay = ((int) $currentDate->day === (int) $originalTask->recurrence_day_of_month);
                }

                if ($matchesDay) {
                    // Prüfen, ob für diesen Tag bereits eine Kopie existiert
                    $existingCopy = Task::where('recurrence_parent_id', $originalTask->id)
                        ->whereDate('planned_start_at', $currentDate->toDateString())
                        ->exists();

                    if (! $existingCopy && $currentDate->greaterThanOrEqualTo($startDate)) {

                        Task::create([
                            'container_id' => $originalTask->original_container_id ?? $originalTask->container_id,
                            'title' => $originalTask->title,
                            'description' => $originalTask->description,
                            'status' => 'open', // Neue Instanz startet frisch
                            'assigned_user_id' => $originalTask->assigned_user_id,

                            'planned_start_at' => $currentDate->copy(),
                            'planned_end_at' => $currentDate->copy(),
                            'due_at' => $originalTask->due_at ? Carbon::parse($originalTask->due_at) : null,

                            'position' => $originalTask->position,
                            'recurrence' => $originalTask->recurrence,
                            'recurrence_parent_id' => $originalTask->id, // Zeigt immer auf das Original
                            'recurrence_day_of_week' => $originalTask->recurrence_day_of_week,
                            'recurrence_day_of_month' => $originalTask->recurrence_day_of_month,
                        ]);

                        $count++;
                    }
                }

                $currentDate->addDay();
            }
        }

        $this->info("$count neue wiederkehrende Aufgaben wurden erstellt.");
    }
}
