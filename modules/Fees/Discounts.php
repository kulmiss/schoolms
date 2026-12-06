<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\Discount;
use Modules\Fees\Models\SiblingRule;
use Modules\Students\Models\Student;

/**
 * Discounts and scholarships (owner or principal only, D102) and the sibling rule (owner only, set
 * once, then applied by itself, D93). The numbers on the charges come from DiscountEngine.
 */
final class Discounts
{
    public function __construct(
        private readonly DiscountEngine $engine,
        private readonly Charges $charges,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @param  list<int>  $feeTypeIds
     */
    public function give(Student $student, AcademicYear $year, string $name, string $kind, int $value, array $feeTypeIds, string $reason, ?int $by): Discount
    {
        $this->charges->writable($year);
        $this->check($kind, $value, $feeTypeIds);

        return DB::transaction(function () use ($student, $year, $name, $kind, $value, $feeTypeIds, $reason, $by): Discount {
            $discount = Discount::query()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'name' => $name, 'kind' => $kind,
                'value' => $value, 'fee_type_ids' => $feeTypeIds, 'reason' => $reason, 'given_by' => $by]);
            $this->engine->recalculate([$student->id], $year->id);
            $this->activity->record('discount.given', ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()],
                ['what' => ['new' => $name], 'value' => ['new' => $this->describe($kind, $value)], 'reason' => ['new' => $reason]]);

            return $discount;
        });
    }

    /** Stops a discount from now on (what it already took off unpaid fees comes back as owed). */
    public function end(Discount $discount, string $reason, ?int $by): void
    {
        if ($discount->ended_at !== null) {
            throw ValidationException::withMessages(['reason' => __('This discount has ended already.')]);
        }

        $this->charges->writable(AcademicYear::query()->findOrFail($discount->academic_year_id));

        DB::transaction(function () use ($discount, $reason, $by): void {
            $discount->update(['ended_at' => now(), 'ended_by' => $by, 'end_reason' => $reason]);
            $this->engine->recalculate([$discount->student_id], $discount->academic_year_id);
            $student = Student::query()->withTrashed()->find($discount->student_id);
            $this->activity->record('discount.ended', ['type' => 'student', 'id' => $student?->ulid, 'label' => $student?->activityLabel()],
                ['what' => ['old' => $discount->name], 'reason' => ['new' => $reason]]);
        });
    }

    /**
     * @param  list<int>  $feeTypeIds
     */
    public function setSiblingRule(int $second, int $third, int $fourth, array $feeTypeIds, ?int $by): SiblingRule
    {
        foreach ([$second, $third, $fourth] as $bp) {
            if ($bp < 0 || $bp > 10000) {
                throw ValidationException::withMessages(['second' => __('Use a percentage from 0 to 100.')]);
            }
        }

        if ($feeTypeIds === [] && max($second, $third, $fourth) > 0) {
            throw ValidationException::withMessages(['types' => __('Choose the fee types it is for.')]);
        }

        return DB::transaction(function () use ($second, $third, $fourth, $feeTypeIds, $by): SiblingRule {
            $rule = SiblingRule::query()->lockForUpdate()->first() ?? new SiblingRule;
            $rule->fill(['second_bp' => $second, 'third_bp' => $third, 'fourth_bp' => $fourth, 'fee_type_ids' => $feeTypeIds, 'set_by' => $by])->save();

            foreach (AcademicYear::query()->whereNull('archived_at')->pluck('id') as $yearId) {
                $this->engine->recalculateYear((int) $yearId);
            }

            $this->activity->record('discount.sibling_rule', ['type' => 'fee_plan', 'id' => null, 'label' => (string) __('Sibling discount')],
                ['second' => ['new' => $second / 100], 'third' => ['new' => $third / 100], 'fourth' => ['new' => $fourth / 100]]);

            return $rule;
        });
    }

    /**
     * @param  list<int>  $feeTypeIds
     */
    private function check(string $kind, int $value, array $feeTypeIds): void
    {
        if (! in_array($kind, Discount::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('Choose a percentage or an amount.')]);
        }

        if ($value <= 0 || ($kind === 'percent' && $value > 10000) || $value > Money::MAX) {
            throw ValidationException::withMessages(['value' => $kind === 'percent' ? __('Use a percentage above 0, at most 100.') : __('Enter an amount above 0.')]);
        }

        if ($feeTypeIds === []) {
            throw ValidationException::withMessages(['types' => __('Choose the fee types it is for.')]);
        }
    }

    private function describe(string $kind, int $value): string
    {
        $school = School::query()->findOrFail($this->context->idOrFail());

        return $kind === 'percent' ? rtrim(rtrim(sprintf('%d.%02d', intdiv($value, 100), $value % 100), '0'), '.').'%' : Money::format($value, $school->currency);
    }
}
