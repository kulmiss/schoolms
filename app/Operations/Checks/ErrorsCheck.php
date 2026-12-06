<?php

declare(strict_types=1);

namespace App\Operations\Checks;

use App\Operations\ErrorCounter;
use App\Operations\WatchdogCheck;

/** Many server errors in the last 15 minutes. */
final class ErrorsCheck implements WatchdogCheck
{
    public function problems(): array
    {
        $count = ErrorCounter::takeRecent();
        $limit = max(1, (int) config('schoolms.watchdog.errors'));

        return $count >= $limit
            ? [['key' => 'errors.many', 'text' => "$count server errors in the last 15 minutes. See storage/logs/laravel.log."]]
            : [];
    }
}
