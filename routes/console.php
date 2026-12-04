<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly jobs (the host runs "php artisan schedule:run" every minute).
Schedule::command('recycle-bin:purge')->dailyAt('02:15')->withoutOverlapping()->onOneServer();
Schedule::command('activity:verify')->dailyAt('03:15')->withoutOverlapping()->onOneServer();
Schedule::command('stats:recount')->dailyAt('01:45')->withoutOverlapping()->onOneServer();
// Every hour: each school has its own "today" (time zone), so reminders arrive soon after its midnight.
Schedule::command('billing:check')->hourlyAt(5)->withoutOverlapping()->onOneServer();
