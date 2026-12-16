<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tasks:generate-recurring')
    ->dailyAt('00:01');
