<?php

use Illuminate\Support\Facades\Schedule;

// Prüft regelmäßig, ob Wiederholungsinstanzen fehlen.
// Funktioniert auch nach einem Neustart des Servers.
Schedule::command('tasks:generate-recurring')
    ->everyMinute()
    ->withoutOverlapping();

// Prüft regelmäßig geplante Starts und überschrittene Deadlines.
Schedule::command('tasks:update-statuses')
    ->everyMinute()
    ->withoutOverlapping();

// Entfernt abgelaufene Authentifizierungstokens.
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:00')
    ->withoutOverlapping();
