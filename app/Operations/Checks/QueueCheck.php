<?php

declare(strict_types=1);

namespace App\Operations\Checks;

use App\Operations\WatchdogCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Waiting jobs nobody runs (is the queue worker running?) and newly failed jobs. */
final class QueueCheck implements WatchdogCheck
{
    public const SINCE = 'watchdog.failed_since';

    public function problems(): array
    {
        $problems = [];

        if (config('queue.default') === 'database') {
            $minutes = max(1, (int) config('schoolms.watchdog.queue_minutes'));
            $oldest = DB::table((string) config('queue.connections.database.table', 'jobs'))
                ->whereNull('reserved_at')->min('available_at');

            if ($oldest !== null && (int) $oldest <= now()->subMinutes($minutes)->getTimestamp()) {
                $waited = (int) floor((now()->getTimestamp() - (int) $oldest) / 60);
                $problems[] = ['key' => 'queue.stuck', 'text' => "Jobs are waiting for $waited minutes. Is the queue worker running?"];
            }
        }

        // failed_at is stored as "Y-m-d H:i:s" (UTC): compare in the same form.
        $since = Cache::get(self::SINCE);
        $now = now()->utc()->toDateTimeString();
        Cache::forever(self::SINCE, $now);
        $failed = is_string($since)
            ? DB::table((string) config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>', $since)->where('failed_at', '<=', $now)->count()
            : 0;

        if ($failed > 0) {
            $problems[] = ['key' => 'queue.failed', 'text' => "$failed background jobs failed since the last check. See: php artisan queue:failed"];
        }

        return $problems;
    }
}
