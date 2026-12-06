<?php

declare(strict_types=1);

namespace App\Operations\Checks;

use App\Backups\Backups;
use App\Operations\WatchdogCheck;

/** Backups are switched off, or the newest one is too old. */
final class BackupCheck implements WatchdogCheck
{
    public function __construct(private readonly Backups $backups) {}

    public function problems(): array
    {
        if ((string) config('schoolms.backups.key') === '') {
            return app()->isProduction()
                ? [['key' => 'backups.off', 'text' => 'Backups are OFF: set SCHOOLMS_BACKUP_KEY (php artisan backup:key).']]
                : [];
        }

        $latest = $this->backups->latest();
        $hours = max(1, (int) config('schoolms.watchdog.backup_hours'));

        if ($latest === null) {
            return [['key' => 'backups.none', 'text' => 'There is no backup yet. Run: php artisan backup:run']];
        }

        $age = (int) floor((time() - (int) filemtime($latest)) / 3600);

        return $age >= $hours
            ? [['key' => 'backups.old', 'text' => "The newest backup is $age hours old. Check the scheduler and php artisan backup:run."]]
            : [];
    }
}
