<?php

declare(strict_types=1);

use App\Demo\LiveDemo;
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
// Daily: closed schools' data warning (7 days before) and deletion on the chosen day (D170).
Schedule::command('schools:retention')->dailyAt('02:20')->withoutOverlapping()->onOneServer();
// Live demo only (D5): a fresh demo every night (a short maintenance page meanwhile).
Schedule::command('demo:reset')->dailyAt('03:40')->withoutOverlapping()->onOneServer()->when(fn (): bool => LiveDemo::on());
