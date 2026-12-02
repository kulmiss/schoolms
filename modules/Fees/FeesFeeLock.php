<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Features\Features;
use App\Fees\FeeLock;
use App\Models\School;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Modules\Fees\Models\StudentCharge;

/**
 * The real fee lock (brief, D97, D108). Off until the school turns it on. When on, a student is
 * locked while the overdue amount (fees past their due day, school date) is above the school's
 * minimum. Credit pays fees by itself, so it is already counted. Fees module OFF = nobody locked.
 */
final class FeesFeeLock implements FeeLock
{
    public function __construct(
        private readonly Features $features,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    public function isLocked(School $school, int $studentId): bool
    {
        return $this->lockedMany($school, [$studentId])[$studentId];
    }

    public function lockedMany(School $school, array $studentIds): array
    {
        $none = array_fill_keys($studentIds, false);

        if ($studentIds === [] || ! $this->features->enabled('fees', $school)) {
            return $none;
        }

        return $this->context->runAs($school, function () use ($school, $studentIds, $none): array {
            if (! $this->settings->bool('fees.lock_on')) {
                return $none;
            }

            $minimum = $this->settings->int('fees.lock_min');
            $today = Carbon::now($school->timezone)->toDateString();
            $overdue = StudentCharge::query()->whereIn('student_id', $studentIds)->whereNull('cancelled_at')->whereDate('due_on', '<', $today)
                ->selectRaw('student_id, sum(cast(amount as signed) - discount - paid) as overdue')->groupBy('student_id')->pluck('overdue', 'student_id');

            $locked = $none;

            foreach ($studentIds as $id) {
                $locked[$id] = (int) ($overdue->get($id) ?? 0) > $minimum;
            }

            return $locked;
        });
    }
}
