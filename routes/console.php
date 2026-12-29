<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('courier:sync')->everyFifteenMinutes()->withoutOverlapping(30);
Schedule::command('market:sync')->everyFiveMinutes()->withoutOverlapping(30);
