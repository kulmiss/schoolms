<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Fraud\FraudAlarm;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\School;
use App\Money\Money;
use App\Support\Sequences;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Taking money. A payment pays the oldest debt first, unless the cashier chooses (brief); it gets
 * the next receipt number of the student's branch (D95). It is never edited or deleted: voiding it
 * (with a reason) gives the money back to the charges it paid.
 */
final class Payments
{
    /** A payment may be dated back this many days (a late entry); never in the future. */
    public const BACKDATE_DAYS = 31;

    public function __construct(
        private readonly Sequences $sequences,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
        private readonly DiscountEngine $discounts,
        private readonly Credits $credits,
        private readonly Closings $closings,
        private readonly FeeNotices $notices,
        private readonly FraudAlarm $alarm,
    ) {}

    /**
     * @param  list<array{charge: string, amount: int}>|null  $split  the cashier's own split, or null for oldest first
     * @param  bool  $extra  the cashier confirmed taking more than is owed: the rest waits for the owner (D92)
     */
    public function take(Student $student, int $amount, string $method, ?string $reference, string $paidOn, ?string $note, ?array $split, ?int $by,
        bool $extra = false): Payment
    {
        $school = $this->school();
        $this->check($school, $amount, $method, $reference, $paidOn);

        $payment = DB::transaction(function () use ($school, $student, $amount, $method, $reference, $paidOn, $note, $split, $by, $extra): Payment {
            // Locked: two cashiers at once cannot pay the same charge twice (student first, like every money step).
            $this->credits->lockStudent($student->id);
            // A day the cashier closed takes no more money (D111).
            $this->closings->assertOpen($by, $paidOn, 'paid_on');
            $open = StudentCharge::query()->where('student_id', $student->id)->whereNull('cancelled_at')
                ->whereRaw('amount > discount + paid')->orderBy('due_on')->orderBy('id')->lockForUpdate()->get();
            $parts = $split === null ? $this->oldestFirst($open, $amount, $extra) : $this->chosen($open, $split, $amount, $extra);
            $advance = $amount - array_sum($parts);
            $branch = $this->branchOf($student);
            $number = $branch->code.'-'.str_pad((string) $this->sequences->next('receipt:'.$branch->id), 6, '0', STR_PAD_LEFT);
            $owed = (int) $open->sum(fn (StudentCharge $c): int => $c->balance());
            $payment = Payment::query()->create(['student_id' => $student->id, 'branch_id' => $branch->id, 'receipt_no' => $number, 'amount' => $amount,
                'balance_after' => $owed - array_sum($parts), 'advance' => $advance, 'advance_status' => $advance > 0 ? 'waiting' : null,
                'method' => $method, 'reference' => $reference, 'paid_on' => $paidOn, 'received_by' => $by, 'note' => $note]);

            foreach ($parts as $chargeId => $part) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'student_charge_id' => $chargeId, 'amount' => $part]);
                StudentCharge::query()->whereKey($chargeId)->increment('paid', $part);
            }

            $this->activity->record('payment.received', ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()],
                ['receipt' => ['new' => $number], 'amount' => ['new' => Money::format($amount, $school->currency)], 'method' => ['new' => $method]]
                + ($advance > 0 ? ['advance' => ['new' => Money::format($advance, $school->currency)]] : []));

            return $payment;
        }, Sequences::RETRIES);

        // The parents get the receipt. Telling them must never undo or block a saved payment.
        rescue(fn (): int => $this->notices->receipt($school, $student, $payment));

        return $payment;
    }

    /** Voids a receipt: the money goes back off the charges it paid. The receipt stays, marked void. */
    public function void(Payment $payment, string $reason, ?int $by): void
    {
        $school = $this->school();

        $label = DB::transaction(function () use ($payment, $reason, $by, $school): string {
            $this->credits->lockStudent($payment->student_id);
            $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($fresh->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('This receipt is void already.')]);
            }

            $this->credits->voidAdvance($fresh, $by);

            $years = [];

            foreach (PaymentAllocation::query()->where('payment_id', $fresh->id)->get() as $part) {
                $charge = StudentCharge::query()->whereKey($part->student_charge_id)->lockForUpdate()->firstOrFail();
                $charge->update(['paid' => $charge->paid - $part->amount]);
                $years[$charge->academic_year_id] = true;
            }

            // More is unpaid again: a discount that was cut short may now apply in full.
            foreach (array_keys($years) as $yearId) {
                $this->discounts->recalculate([$fresh->student_id], $yearId);
            }

            $fresh->update(['voided_at' => now(), 'voided_by' => $by, 'void_reason' => $reason]);
            $payment->setRawAttributes($fresh->getAttributes(), true);
            $student = Student::query()->withTrashed()->find($fresh->student_id);
            $this->activity->record('payment.voided', ['type' => 'student', 'id' => $student?->ulid, 'label' => $student?->activityLabel()],
                ['receipt' => ['old' => $fresh->receipt_no], 'amount' => ['old' => Money::format($fresh->amount, $school->currency)], 'reason' => ['new' => $reason]]);

            return $fresh->receipt_no.' · '.Money::format($fresh->amount, $school->currency).' · '.($student?->fullName() ?? '');
        });

        // Fraud check (D163): a void after the receipt's day was closed, or many voids by one person in a day.
        $voider = $by === null ? null : Membership::query()->with('user')->find($by)?->user;

        if ($voider !== null) {
            $afterClosing = $payment->received_by !== null && $this->closings->active($payment->received_by, $payment->paid_on->toDateString()) !== null;
            // Start of the school's day, in the time zone dates are stored in.
            $startOfDay = Carbon::parse($this->today(), $school->timezone)->startOfDay()->setTimezone((string) config('app.timezone'));
            $voidsToday = Payment::query()->where('voided_by', $by)->where('voided_at', '>=', $startOfDay)->count();
            $this->alarm->voided($voider, $label, $afterClosing, $voidsToday);
        }
    }

    /** Today in the school's time zone. */
    public function today(): string
    {
        return Carbon::now($this->school()->timezone)->toDateString();
    }

    /**
     * @param  Collection<int, StudentCharge>  $open
     * @return array<int, int> charge id => amount
     */
    private function oldestFirst(Collection $open, int $amount, bool $extra): array
    {
        $parts = [];
        $left = $amount;

        foreach ($open as $charge) {
            if ($left === 0) {
                break;
            }

            $part = min($left, $charge->balance());
            $parts[$charge->id] = $part;
            $left -= $part;
        }

        if ($left > 0 && ! $extra) {
            throw ValidationException::withMessages(['amount' => __('This is more than the student owes (:owed).', [
                'owed' => Money::format($amount - $left, $this->school()->currency)])]);
        }

        return $parts;
    }

    /**
     * @param  Collection<int, StudentCharge>  $open
     * @param  list<array{charge: string, amount: int}>  $split
     * @return array<int, int> charge id => amount
     */
    private function chosen(Collection $open, array $split, int $amount, bool $extra): array
    {
        $byUlid = $open->keyBy('ulid');
        $parts = [];

        foreach ($split as $i => $line) {
            $charge = $byUlid->get($line['charge']);

            if ($charge === null || isset($parts[$charge->id])) {
                throw ValidationException::withMessages(["split.$i.charge" => __('This is not something the student still owes.')]);
            }

            if ($line['amount'] <= 0 || $line['amount'] > $charge->balance()) {
                throw ValidationException::withMessages(["split.$i.amount" => __('Enter at most what is still owed on this line.')]);
            }

            $parts[$charge->id] = $line['amount'];
        }

        $owed = (int) $open->sum(fn (StudentCharge $c): int => $c->balance());

        // With extra money, the parts must pay everything owed first; the rest waits for the owner.
        if ($extra ? (array_sum($parts) !== $owed || $amount <= $owed) : array_sum($parts) !== $amount) {
            throw ValidationException::withMessages(['split' => __('The parts must add up to the amount paid.')]);
        }

        return $parts;
    }

    private function check(School $school, int $amount, string $method, ?string $reference, string $paidOn): void
    {
        if ($amount <= 0 || $amount > Money::MAX) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        }

        if (! in_array($method, Payment::METHODS, true)) {
            throw ValidationException::withMessages(['method' => __('Choose how it was paid.')]);
        }

        if ($method !== 'cash' && ($reference === null || trim($reference) === '')) {
            throw ValidationException::withMessages(['reference' => __('Enter the bank or mobile money reference.')]);
        }

        $today = Carbon::now($school->timezone);

        if ($paidOn > $today->toDateString() || $paidOn < $today->copy()->subDays(self::BACKDATE_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => __('The date must be today or in the last :days days.', ['days' => self::BACKDATE_DAYS])]);
        }
    }

    /** The branch of the student's current class, else the main branch (receipt numbers run per branch). */
    private function branchOf(Student $student): Branch
    {
        $branchId = Enrollment::query()->where('student_id', $student->id)->whereNull('ends_on')->orderByDesc('starts_on')->value('branch_id');

        $branch = Branch::query()->where('id', $branchId)->first();

        return $branch ?? Branch::query()->orderByDesc('is_main')->orderBy('id')->firstOrFail();
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
