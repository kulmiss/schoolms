<?php

declare(strict_types=1);

namespace App\Operations;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Counts reported server errors, for the watchdog (every 15 minutes) and the daily summary. */
final class ErrorCounter
{
    public const RECENT = 'watchdog.errors';

    public static function bump(): void
    {
        try {
            Cache::add(self::RECENT, 0, now()->addDay());
            Cache::increment(self::RECENT);
            $day = self::dayKey(now()->utc()->toDateString());
            Cache::add($day, 0, now()->addDays(3));
            Cache::increment($day);
        } catch (Throwable) {
            // Counting must never break error reporting itself (e.g. the cache is down too).
        }
    }

    /** Errors since the last call (the watchdog's 15 minutes), and starts counting again. */
    public static function takeRecent(): int
    {
        return (int) Cache::pull(self::RECENT, 0);
    }

    public static function onDay(string $date): int
    {
        return (int) Cache::get(self::dayKey($date), 0);
    }

    private static function dayKey(string $date): string
    {
        return 'watchdog.errors.'.$date;
    }
}
