<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Housekeeping. Needs ONE cron entry on the host:  * * * * *  php /path/to/artisan schedule:run
 * (On 20i: Hosting package > Scheduled Tasks.)
 */
Schedule::command('zaari:prune-carts')->dailyAt('03:10');
Schedule::command('auth:clear-resets')->dailyAt('03:20');
Schedule::command('zaari:release-reservations')->everyFifteenMinutes();
Schedule::command('zaari:abandoned-carts')->hourlyAt(25);
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:30');

// Only when a real queue is configured (QUEUE_CONNECTION=database/redis): process mail and other jobs every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()->withoutOverlapping()->runInBackground()
    ->when(fn () => config('queue.default') !== 'sync');
