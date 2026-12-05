<?php

declare(strict_types=1);

namespace App\Schools;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\School;
use App\Tenancy\CurrentSchool;

/**
 * Plan limits (D23). null = unlimited. A school without a plan uses the Free plan.
 */
final class PlanLimits
{
    public function __construct(private readonly CurrentSchool $context) {}

    public function plan(School $school): ?Plan
    {
        return $school->plan_id !== null
            ? Plan::query()->find($school->plan_id)
            : Plan::query()->where('key', Plan::FREE)->first();
    }

    public function maxBranches(School $school): ?int
    {
        return $this->plan($school)?->max_branches;
    }

    /** Students in one extra pack (brief: extra 500-student packs on Pro). */
    public const PACK_STUDENTS = 500;

    /** Most active students the school's plan allows, extra packs included (null = no limit). */
    public function maxStudents(School $school): ?int
    {
        $max = $this->plan($school)?->max_students;

        return $max === null ? null : $max + (int) $school->plan_packs * self::PACK_STUDENTS;
    }

    public function canAddBranch(School $school): bool
    {
        $max = $this->maxBranches($school);

        return $max === null || $this->context->runAs($school, fn (): int => Branch::query()->count()) < $max;
    }
}
