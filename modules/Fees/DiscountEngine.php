<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Money\Money;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\Discount;
use Modules\Fees\Models\SiblingRule;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Works out every charge's discount from the rules (D104–D107), from scratch each time:
 * 1. percentage discounts, 2. the sibling rule, 3. fixed discounts (oldest fee first).
 * Each charge is capped at what is still unpaid (D105), so paid money is never given back.
 * Charges are locked like in payments, so a payment and a recalculation never cross.
 */
final class DiscountEngine
{
    private const CHUNK = 300;

    public function __construct(private readonly Credits $credits) {}

    /**
     * @param  array<int, mixed>  $studentIds  ids as the database gives them
     */
    public function recalculate(array $studentIds, int $yearId): void
    {
        $ids = array_values(array_unique(array_map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $studentIds)));

        foreach (array_chunk(array_filter($ids), self::CHUNK) as $chunk) {
            DB::transaction(fn () => $this->chunk($chunk, $yearId));
        }
    }

    /** Everyone who has fees in a year (after the sibling rule changes, for example). */
    public function recalculateYear(int $yearId): void
    {
        $this->recalculate(StudentCharge::query()->where('academic_year_id', $yearId)->distinct()->pluck('student_id')->all(), $yearId);
    }

    /** A child's family, birth date or status changed: their family (old and new) is worked out again. */
    public function familyChanged(Student $student, mixed $oldFamily): void
    {
        $families = array_values(array_filter([$student->family_id, is_numeric($oldFamily) ? (int) $oldFamily : null]));
        $ids = $families === [] ? [$student->id]
            : Student::query()->withTrashed()->whereIn('family_id', $families)->pluck('id')->push($student->id)->unique()->values()->all();
        $years = StudentCharge::query()->whereIn('student_id', $ids)
            ->whereIn('academic_year_id', AcademicYear::query()->whereNull('archived_at')->select('id'))->distinct()->pluck('academic_year_id');

        foreach ($years as $yearId) {
            $this->recalculate($ids, (int) $yearId);
        }
    }

    /**
     * The brothers and sisters of these students who study this year, with their place: 1 = oldest.
     *
     * @param  list<int>  $studentIds
     * @return array<int, int> student id => place among siblings (only students with a family)
     */
    public function places(array $studentIds, int $yearId): array
    {
        $families = Student::query()->whereIn('id', $studentIds)->whereNotNull('family_id')->pluck('family_id')->unique()->values()->all();

        if ($families === []) {
            return [];
        }

        $children = Student::query()->whereIn('family_id', $families)->where('status', 'active')
            ->whereIn('id', Enrollment::query()->where('academic_year_id', $yearId)->whereNull('ends_on')->select('student_id'))
            ->get(['id', 'family_id', 'date_of_birth']);
        $places = [];

        foreach ($children->groupBy('family_id') as $family) {
            $ordered = $family->sortBy(fn (Student $s): string => sprintf('%s %012d', $s->date_of_birth?->toDateString() ?? '9999-99-99', $s->id))->values();

            foreach ($ordered as $i => $child) {
                $places[$child->id] = $i + 1;
            }
        }

        return $places;
    }

    /**
     * @param  list<int>  $ids
     */
    private function chunk(array $ids, int $yearId): void
    {
        // Students first, like every money step (no two steps wait on each other).
        Student::query()->withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
        $charges = StudentCharge::query()->whereIn('student_id', $ids)->where('academic_year_id', $yearId)->whereNull('cancelled_at')
            ->orderBy('due_on')->orderBy('id')->lockForUpdate()->get();

        if ($charges->isEmpty()) {
            return;
        }

        $discounts = Discount::query()->whereIn('student_id', $ids)->where('academic_year_id', $yearId)->whereNull('ended_at')
            ->orderBy('id')->get()->groupBy('student_id');
        $rule = SiblingRule::query()->first();
        $places = $rule === null ? [] : $this->places($ids, $yearId);
        $rows = [];
        $totals = [];

        foreach ($charges->groupBy('student_id') as $studentId => $own) {
            $mine = $discounts->get($studentId) ?? collect();
            $room = $own->mapWithKeys(fn (StudentCharge $c): array => [$c->id => max(0, $c->amount - $c->paid)])->all();
            $give = function (StudentCharge $charge, ?int $discountId, int $amount) use (&$room, &$rows, &$totals): void {
                $part = min($amount, $room[$charge->id]);

                if ($part > 0) {
                    $room[$charge->id] -= $part;
                    $rows[] = ['charge' => $charge->id, 'discount' => $discountId, 'amount' => $part];
                    $totals[$charge->id] = ($totals[$charge->id] ?? 0) + $part;
                }
            };

            // 1. Percentages.
            foreach ($mine->where('kind', 'percent') as $discount) {
                foreach ($own->whereIn('fee_type_id', $discount->fee_type_ids) as $charge) {
                    $give($charge, $discount->id, Money::percentOf($charge->amount, $discount->value));
                }
            }

            // 2. The sibling rule (only students with a family place).
            $percent = $rule === null ? 0 : $rule->percentFor($places[$studentId] ?? 1);

            if ($rule !== null && $percent > 0) {
                foreach ($own->whereIn('fee_type_id', $rule->fee_type_ids) as $charge) {
                    $give($charge, null, Money::percentOf($charge->amount, $percent));
                }
            }

            // 3. Fixed amounts, oldest fee first.
            foreach ($mine->where('kind', 'fixed') as $discount) {
                $left = $discount->value;

                foreach ($own->whereIn('fee_type_id', $discount->fee_type_ids) as $charge) {
                    if ($left === 0) {
                        break;
                    }

                    $before = $room[$charge->id];
                    $give($charge, $discount->id, $left);
                    $left -= $before - $room[$charge->id];
                }
            }
        }

        $chargeIds = $charges->pluck('id')->all();
        ChargeDiscount::query()->whereIn('student_charge_id', $chargeIds)->delete();
        $now = now();
        $schoolId = $charges->firstOrFail()->school_id;

        foreach (array_chunk($rows, 500) as $insert) {
            ChargeDiscount::query()->insert(array_map(fn (array $r): array => ['school_id' => $schoolId, 'student_charge_id' => $r['charge'],
                'discount_id' => $r['discount'], 'amount' => $r['amount'], 'created_at' => $now, 'updated_at' => $now], $insert));
        }

        foreach ($charges as $charge) {
            $total = $totals[$charge->id] ?? 0;

            if ($charge->discount !== $total) {
                StudentCharge::query()->whereKey($charge->id)->update(['discount' => $total]);
            }
        }

        // Credit pays what is left (D92).
        $this->credits->use($ids);
    }
}
