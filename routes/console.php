<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('courier:sync')->everyFifteenMinutes()->withoutOverlapping(30);
Schedule::command('market:sync')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('messages:send')->everyMinute()->withoutOverlapping(5);
Schedule::command('messages:send --check')->hourlyAt(20)->withoutOverlapping(10);
