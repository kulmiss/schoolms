<?php

declare(strict_types=1);

namespace App\Fees;

use App\Models\School;

/** Used until the Fees module is there: nobody's results are held. */
final class NoFeeLock implements FeeLock
{
    public function isLocked(School $school, int $studentId): bool
    {
        return false;
    }

    public function lockedMany(School $school, array $studentIds): array
    {
        return array_fill_keys($studentIds, false);
    }
}
