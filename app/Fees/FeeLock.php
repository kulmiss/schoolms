<?php

declare(strict_types=1);

namespace App\Fees;

use App\Models\School;

/**
 * The fee lock (brief): a child counts as unpaid when the overdue amount is above the
 * school's small minimum. Then results and report cards are held from the parent and the
 * student until it is paid. The Fees module (Phase 5) gives the real answer; until then
 * no child is locked.
 */
interface FeeLock
{
    /** Is this student's family behind on fees, so results are held? */
    public function isLocked(School $school, int $studentId): bool;

    /**
     * The same for many students at once.
     *
     * @param  list<int>  $studentIds
     * @return array<int, bool> student id => locked
     */
    public function lockedMany(School $school, array $studentIds): array;
}
