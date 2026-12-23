<?php

use Illuminate\Support\Facades\Schedule;

// Run with `php artisan schedule:work` in development, or a cron entry in production.
Schedule::command('documents:purge-trash')->dailyAt('03:00');
Schedule::command('auth:clear-resets')->everySixHours();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('guests:purge')->everyTenMinutes();
Schedule::command('processing:prune')->hourly();
