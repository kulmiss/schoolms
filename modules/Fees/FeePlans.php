<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\FeeInstalment;
use Modules\Fees\Models\FeeStructure;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StudentCharge;

/**
 * Fee plans: one fee type for one class in one year, split into instalments. Saving a plan
 * updates what students owe: changed amounts and dates are followed by charges nothing was paid or
 * discounted on yet (and dates only where the office did not move them for that student); removed
 * instalments cancel their unpaid charges; the class's students are charged the new ones.
 */
final class FeePlans
{
    public const MAX_INSTALMENTS = 24;

    /** Fees may be due up to this many days before the school year starts (paid in advance). */
    public const DAYS_BEFORE_YEAR = 183;

    public function __construct(
        private readonly Charges $charges,
        private readonly ActivityLog $activity,
        private readonly DiscountEngine $discounts,
        private readonly Credits $credits,
    ) {}

    /**
     * @param  list<array{id: string|null, name: string, amount: int, due_on: string}>  $instalments  empty = remove the plan
     * @return array{structure: FeeStructure|null, added: int, kept: int}
     */
    public function save(AcademicYear $year, SchoolClass $class, FeeType $type, array $instalments): array
    {
        $this->charges->writable($year);
        $this->check($year, $instalments);

        return DB::transaction(function () use ($year, $class, $type, $instalments): array {
            $structure = FeeStructure::query()->where('academic_year_id', $year->id)->where('class_id', $class->id)
                ->where('fee_type_id', $type->id)->lockForUpdate()->first();

            if ($structure === null && $instalments === []) {
                return ['structure' => null, 'added' => 0, 'kept' => 0];
            }

            $structure ??= FeeStructure::query()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'fee_type_id' => $type->id]);
            $current = FeeInstalment::query()->where('fee_structure_id', $structure->id)->get()->keyBy('ulid');
            $kept = 0;

            $keptIds = array_filter(array_column($instalments, 'id'));

            // filter(), not except(): on database rows except() compares row ids, not these keys.
            foreach ($current->filter(fn (FeeInstalment $i): bool => ! in_array($i->ulid, $keptIds, true)) as $removed) {
                $this->remove($removed);
            }

            foreach ($instalments as $sort => $line) {
                $existing = $line['id'] === null ? null : $current->get($line['id']);

                if ($line['id'] !== null && $existing === null) {
                    throw ValidationException::withMessages(['instalments' => __('This plan was changed by someone else. Reload the page.')]);
                }

                if ($existing === null) {
                    FeeInstalment::query()->create(['fee_structure_id' => $structure->id, 'name' => $line['name'], 'amount' => $line['amount'],
                        'due_on' => $line['due_on'], 'sort' => $sort]);

                    continue;
                }

                $kept += $this->change($existing, $type, $line, $sort);
            }

            if ($instalments === []) {
                $structure->delete();
            }

            $added = $instalments === [] ? 0 : $this->charges->chargeYear($year, $class->id);
            // Amounts may have changed: work out the discounts again for everyone with this fee type this year.
            $this->discounts->recalculate(StudentCharge::query()->where('academic_year_id', $year->id)->where('fee_type_id', $type->id)
                ->distinct()->pluck('student_id')->all(), $year->id);
            $total = array_sum(array_column($instalments, 'amount'));
            $this->activity->record('fees.plan_saved', ['type' => 'fee_plan', 'id' => $instalments === [] ? null : $structure->ulid,
                'label' => $class->name.' · '.$type->name.' · '.$year->name],
                ['instalments' => ['new' => count($instalments)], 'total' => ['new' => $total], 'charged' => ['new' => $added]]);

            return ['structure' => $instalments === [] ? null : $structure->refresh(), 'added' => $added, 'kept' => $kept];
        });
    }

    /**
     * @param  array{id: string|null, name: string, amount: int, due_on: string}  $line
     * @return int students whose charge keeps the old amount (something was paid)
     */
    private function change(FeeInstalment $instalment, FeeType $type, array $line, int $sort): int
    {
        $oldDue = $instalment->due_on->toDateString();
        $instalment->update(['name' => $line['name'], 'amount' => $line['amount'], 'due_on' => $line['due_on'], 'sort' => $sort]);
        $open = StudentCharge::query()->where('fee_instalment_id', $instalment->id)->whereNull('cancelled_at');
        // Credit that paid these goes back to the book; it pays the new amounts again afterwards.
        $this->credits->release(array_values(array_map(intval(...), (clone $open)->pluck('id')->all())));
        // Nothing paid yet: the new amount is used (discounts are worked out again afterwards).
        $untouched = (clone $open)->where('paid', 0);

        (clone $untouched)->update(['amount' => $line['amount'], 'description' => mb_substr($type->name.' · '.$line['name'], 0, 120)]);
        // A date moved for one student stays as the office set it.
        (clone $open)->whereDate('due_on', $oldDue)->whereDate('original_due_on', $oldDue)
            ->update(['due_on' => $line['due_on'], 'original_due_on' => $line['due_on']]);
        (clone $open)->whereColumn('due_on', '!=', 'original_due_on')->update(['original_due_on' => $line['due_on']]);

        return (clone $open)->where('amount', '!=', $line['amount'])->count();
    }

    /** A removed instalment: its charges are cancelled, unless something was paid or discounted. */
    private function remove(FeeInstalment $instalment): void
    {
        $open = StudentCharge::query()->where('fee_instalment_id', $instalment->id)->whereNull('cancelled_at');
        // Credit that paid these goes back to the book; only cash payments stop the removal.
        $this->credits->release(array_values(array_map(intval(...), (clone $open)->pluck('id')->all())));

        if ((clone $open)->where('paid', '>', 0)->exists()) {
            throw ValidationException::withMessages(['instalments' => __('Some students already paid part of ":name". Undo those payments first.', [
                'name' => $instalment->name])]);
        }

        ChargeDiscount::query()->whereIn('student_charge_id', (clone $open)->select('id'))->delete();
        (clone $open)->update(['cancelled_at' => now(), 'cancel_reason' => __('Removed from the fee plan'), 'discount' => 0]);
        $instalment->delete();
    }

    /**
     * @param  list<array{id: string|null, name: string, amount: int, due_on: string}>  $instalments
     */
    private function check(AcademicYear $year, array $instalments): void
    {
        if (count($instalments) > self::MAX_INSTALMENTS) {
            throw ValidationException::withMessages(['instalments' => __('At most :max parts.', ['max' => self::MAX_INSTALMENTS])]);
        }

        $first = Carbon::parse($year->starts_on)->subDays(self::DAYS_BEFORE_YEAR)->toDateString();
        $last = $year->ends_on->toDateString();

        foreach ($instalments as $i => $line) {
            $this->charges->checkAmount($line['amount']);

            if ($line['due_on'] < $first || $line['due_on'] > $last) {
                throw ValidationException::withMessages(["instalments.$i.due_on" => __('The due date must be in the school year (or up to 6 months before it starts).')]);
            }
        }
    }
}
