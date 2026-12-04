<?php

declare(strict_types=1);

namespace App\Fraud;

use App\Models\User;

/** Used while the Fraud module is not installed: no alerts; a big mark change is more than 20 points. */
final class QuietAlarm implements FraudAlarm
{
    public const MARK_POINTS = 20;

    public function isBigMarkChange(float $points, bool $passFailChanged): bool
    {
        return $passFailChanged || $points > self::MARK_POINTS + 1e-9;
    }

    public function markChanged(User $by, string $label, float $points, bool $passFailChanged): void {}

    public function voided(User $by, string $label, bool $afterClosing, int $voidsToday): void {}

    public function deleted(int $actorUserId): void {}
}
