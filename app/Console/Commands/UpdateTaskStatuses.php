<?php

namespace App\Console\Commands;

use App\Services\TaskLifecycleService;
use Illuminate\Console\Command;

class UpdateTaskStatuses extends Command
{
    protected $signature = 'tasks:update-statuses';

    protected $description =
        'Aktualisiert zeitabhängige Aufgabenstatus';

    /**
     * Führt die automatische Statusverwaltung aus
     * und gibt eine Zusammenfassung der Änderungen aus.
     */
    public function handle(
        TaskLifecycleService $lifecycle
    ): int {
        $result = $lifecycle->synchronizeStatuses();

        $this->info(
            "Im Verzug: {$result['overdue']}"
        );

        $this->info(
            "Wieder in Bearbeitung: {$result['resumed']}"
        );

        $this->info(
            "Automatisch begonnen: {$result['started']}"
        );

        return self::SUCCESS;
    }
}
