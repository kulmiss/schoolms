<?php

declare(strict_types=1);

namespace App\Fraud;

use App\Models\User;

/**
 * Fraud checks (D163). Modules report what happened; the Fraud module (when on) decides with the school's
 * limits and alerts the owner. Until then nothing is alerted, and a "big" mark change keeps the default rule.
 */
interface FraudAlarm
{
    /**
     * Is a change of a published mark big? More than the school's limit in points (of 100), or pass ↔ fail
     * on a words scale (D83, D166).
     */
    public function isBigMarkChange(float $points, bool $passFailChanged): bool;

    /** A published mark was changed (the change approved by $by). */
    public function markChanged(User $by, string $label, float $points, bool $passFailChanged): void;

    /**
     * A receipt was voided by $by: after its day was closed by the cashier, or the $voidsToday-th void
     * by $by today (this one included).
     */
    public function voided(User $by, string $label, bool $afterClosing, int $voidsToday): void;

    /** Someone deleted or archived a record (activity log). */
    public function deleted(int $actorUserId): void;
}
