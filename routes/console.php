<?php

use Illuminate\Support\Facades\Schedule;

// prüft täglich ob neue recurring tasks erstellt sollten
Schedule::command('tasks:generate-recurring')
    ->dailyAt('00:01');
// abgelaufene Token entfernung aus der Datenbank
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:00')
    ->withoutOverlapping();
