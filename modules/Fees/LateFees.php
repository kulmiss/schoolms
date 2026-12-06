<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Models\School;
use App\Money\Money;
use App\Settings\SchoolSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;

/**
 * Late fees (D91): one late fee per plan instalment, added when it is still unpaid the set number
 * of grace days after its due date; a fixed amount or a % of the instalment. Never twice, also not
 * after a waiver (D103). Checked every hour against each school's own date.
 */
final class LateFees
{
    public const KINDS = ['off', 'fixed', 'percent'];

    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly ActivityLog $activity,
        private readonly DiscountEngine $discounts,
    ) {}

    /** Adds the late fees due today in the current school. Returns how many were added. */
    public function apply(School $school): int
    {
        $kind = (string) $this->settings->get('fees.late_fee_kind');
        $value = (int) $this->settings->get('fees.late_fee_value');
        $grace = (int) $this->settings->get('fees.late_fee_grace_days');

        if ($kind === 'off' || $value <= 0) {
            return 0;
        }

        $today = Carbon::now($school->timezone)->toDateString();
        $dueBefore = Carbon::parse($today)->subDays($grace)->toDateString();
        $late = StudentCharge::query()->whereNotNull('fee_instalment_id')->whereNull('cancelled_at')->whereNull('late_for_charge_id')
            ->where('due_on', '<', $dueBefore)->whereRaw('amount > discount + paid')
            ->whereNotIn('id', StudentCharge::query()->whereNotNull('late_for_charge_id')->select('late_for_charge_id'))
            ->whereIn('academic_year_id', AcademicYear::query()->whereNull('archived_at')->select('id'))
            ->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))
            ->orderBy('id')->get();

        if ($late->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($late, $kind, $value, $today, $school): int {
            $type = $this->lateFeeType();
            $now = now();
            $rows = $late->map(fn (StudentCharge $c): array => ['school_id' => $school->id, 'ulid' => strtolower((string) Str::ulid()),
                'student_id' => $c->student_id, 'academic_year_id' => $c->academic_year_id, 'fee_type_id' => $type->id, 'fee_instalment_id' => null,
                'late_for_charge_id' => $c->id, 'description' => mb_substr(__('Late fee').' · '.$c->description, 0, 120),
                'amount' => $kind === 'fixed' ? $value : max(1, Money::percentOf($c->amount, $value)), 'paid' => 0, 'discount' => 0,
                'due_on' => $today, 'original_due_on' => $today, 'created_at' => $now, 'updated_at' => $now])->all();

            foreach (array_chunk($rows, 500) as $insert) {
                StudentCharge::query()->insert($insert);
            }

            foreach ($late->groupBy('academic_year_id') as $yearId => $charges) {
                $this->discounts->recalculate($charges->pluck('student_id')->all(), (int) $yearId);
            }

            $this->activity->record('fees.late_fees_added', ['type' => 'fee_plan', 'id' => null, 'label' => (string) __('Late fees')],
                ['count' => ['new' => count($rows)]]);

            return count($rows);
        });
    }

    /** Takes a late fee back (D103: with a reason; never added again). */
    public function waive(StudentCharge $charge, string $reason, ?int $by, Charges $charges): void
    {
        if ($charge->late_for_charge_id === null) {
            throw ValidationException::withMessages(['charge' => __('This is not a late fee.')]);
        }

        $charges->cancel($charge, $reason, $by);
    }

    /** The fee type late fees are charged as: made once, when first needed. */
    private function lateFeeType(): FeeType
    {
        $type = FeeType::query()->withTrashed()->where('code', 'LATE')->first();

        if ($type !== null && $type->trashed()) {
            $type->restore();
        }

        return $type ?? FeeType::query()->create(['name' => (string) __('Late fee'), 'code' => 'LATE', 'sort' => 999]);
    }
}
