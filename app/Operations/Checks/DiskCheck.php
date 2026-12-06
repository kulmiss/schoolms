<?php

declare(strict_types=1);

namespace App\Operations\Checks;

use App\Operations\WatchdogCheck;

/** The server disk is almost full. */
final class DiskCheck implements WatchdogCheck
{
    public function problems(): array
    {
        $percent = self::freePercent();
        $limit = (int) config('schoolms.watchdog.disk_free_percent');

        return $percent !== null && $percent < $limit
            ? [['key' => 'disk.low', 'text' => "Only $percent% of the disk is free. Free space or make the disk bigger."]]
            : [];
    }

    /** Free space of the disk that holds storage/, in whole percent; null when unknown. */
    public static function freePercent(): ?int
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return $free === false || $total === false || $total <= 0 ? null : (int) floor($free / $total * 100);
    }
}
