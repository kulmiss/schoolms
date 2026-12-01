<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Models\School;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Modules\Students\Models\Student;

/**
 * The plan's student limit. Only active students count (left, alumni and
 * deleted students do not). Call inside a transaction: the school row is
 * locked, so two people can never pass the limit at the same moment.
 */
final class StudentLimit
{
    public function __construct(
        private readonly PlanLimits $limits,
        private readonly CurrentSchool $context,
    ) {}

    /** Stops (402) when one more active student would pass the plan limit. */
    public function assertRoomForOne(): void
    {
        $school = $this->context->get() ?? abort(403);
        $max = $this->limits->maxStudents($school);

        if ($max === null) {
            return;
        }

        if (DB::transactionLevel() > 0) {
            School::query()->whereKey($school->id)->lockForUpdate()->first();
        }

        if (Student::query()->where('status', 'active')->count() >= $max) {
            abort(402, __('Your plan allows :max active students. Ask for an upgrade to add more.', ['max' => (string) $max]));
        }
    }
}
