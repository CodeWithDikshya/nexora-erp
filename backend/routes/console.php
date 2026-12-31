<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('stock:reconcile')->dailyAt('02:00');
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
Schedule::command('queue:prune-failed --hours=336')->daily();
