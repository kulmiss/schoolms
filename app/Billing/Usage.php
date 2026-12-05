<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Plan;
use App\Models\School;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Closure;

/**
 * How much of its plan a school uses (students, branches, staff, storage). The core counts
 * branches, staff and storage; a module adds its own count (Students adds "students").
 */
final class Usage
{
    /** Usage key → the plan limit it is measured against. */
    public const LIMITS = ['students' => 'max_students', 'branches' => 'max_branches', 'staff' => 'max_staff', 'storage_mb' => 'storage_mb'];

    /** @var array<string, Closure(): int> */
    private array $counters = [];

    /**
     * @param  Closure(): int  $count  runs inside the school's context
     */
    public function register(string $key, Closure $count): void
    {
        if (! array_key_exists($key, self::LIMITS)) {
            throw new \InvalidArgumentException("Unknown usage [$key].");
        }

        $this->counters[$key] = $count;
    }

    /**
     * @return array<string, int> only the counts that are registered
     */
    public function of(School $school): array
    {
        // Resolved per call: this registry lives for the whole process, the school context per request.
        return app(CurrentSchool::class)->runAs($school, function (): array {
            $usage = [];

            foreach ($this->counters as $key => $count) {
                $usage[$key] = $count();
            }

            return $usage;
        });
    }

    /**
     * Every count next to the plan's limit (null = no limit). Extra packs raise the student limit.
     *
     * @return list<array{key: string, used: int, limit: int|null}>
     */
    public function report(School $school, ?Plan $plan = null): array
    {
        $limits = app(PlanLimits::class);
        $plan ??= $limits->plan($school);
        $rows = [];

        foreach ($this->of($school) as $key => $used) {
            $limit = $key === 'students' && $plan?->id === $school->plan_id
                ? $limits->maxStudents($school)
                : $plan?->getAttribute(self::LIMITS[$key]);
            $rows[] = ['key' => $key, 'used' => $used, 'limit' => is_int($limit) ? $limit : null];
        }

        return $rows;
    }

    /** True when the school fits in a plan's limits (used to drop a school to Free, brief). */
    public function fits(School $school, Plan $plan): bool
    {
        foreach ($this->report($school, $plan) as $row) {
            if ($row['limit'] !== null && $row['used'] > $row['limit']) {
                return false;
            }
        }

        return true;
    }
}
