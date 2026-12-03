<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Models\CreditEntry;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;

/**
 * Extra money and credit (D92, D108). Extra money on a payment waits for the owner: approved, it
 * goes into the student's credit book and pays the oldest unpaid fees by itself; refused, it is
 * given back. Credit can be given back too: the accountant asks, the owner decides, the cashier
 * pays out. Every step locks the student first, so two people can never spend the same credit.
 */
final class Credits
{
    public function __construct(
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
        private readonly Closings $closings,
    ) {}

    /** What is in the student's credit book now. */
    public function balance(int $studentId): int
    {
        return (int) CreditEntry::query()->where('student_id', $studentId)->sum('amount');
    }

    /** Credit already asked back and waiting for the owner. */
    public function reserved(int $studentId): int
    {
        return (int) Refund::query()->where('student_id', $studentId)->where('kind', 'credit')->where('status', 'waiting')->sum('amount');
    }

    /**
     * Pays the oldest unpaid fees with what is in the credit book. Call inside a transaction
     * that already locked these students.
     *
     * @param  list<int>  $studentIds
     */
    public function use(array $studentIds): void
    {
        $balances = CreditEntry::query()->whereIn('student_id', $studentIds)->selectRaw('student_id, sum(amount) as credit')
            ->groupBy('student_id')->pluck('credit', 'student_id');

        foreach ($balances as $studentId => $credit) {
            $left = (int) $credit - $this->reserved((int) $studentId);

            if ($left <= 0) {
                continue;
            }

            $open = StudentCharge::query()->where('student_id', $studentId)->whereNull('cancelled_at')->whereRaw('amount > discount + paid')
                ->orderBy('due_on')->orderBy('id')->lockForUpdate()->get();

            foreach ($open as $charge) {
                if ($left === 0) {
                    break;
                }

                $part = min($left, $charge->balance());
                CreditEntry::query()->create(['student_id' => (int) $studentId, 'kind' => 'used', 'amount' => -$part, 'student_charge_id' => $charge->id]);
                StudentCharge::query()->whereKey($charge->id)->increment('paid', $part);
                $left -= $part;
            }
        }
    }

    /**
     * Puts credit that paid these charges back into the credit book, so the charges can be
     * cancelled or changed. Cash paid on them stays. Call inside a transaction that locked the students.
     *
     * @param  list<int>  $chargeIds
     */
    public function release(array $chargeIds): void
    {
        if ($chargeIds === []) {
            return;
        }

        $used = CreditEntry::query()->whereIn('student_charge_id', $chargeIds)->selectRaw('student_charge_id, student_id, sum(amount) as net')
            ->groupBy('student_charge_id', 'student_id')->get();

        foreach ($used as $line) {
            $part = -(int) $line->getAttribute('net');

            if ($part <= 0) {
                continue;
            }

            CreditEntry::query()->create(['student_id' => (int) $line->getAttribute('student_id'), 'kind' => 'returned', 'amount' => $part,
                'student_charge_id' => (int) $line->getAttribute('student_charge_id')]);
            StudentCharge::query()->whereKey((int) $line->getAttribute('student_charge_id'))->decrement('paid', $part);
        }
    }

    public function approveAdvance(Payment $payment, ?int $by): void
    {
        DB::transaction(function () use ($payment, $by): void {
            $this->lockStudent($payment->student_id);
            $fresh = $this->waitingAdvance($payment);
            $fresh->update(['advance_status' => 'approved', 'advance_decided_by' => $by, 'advance_decided_at' => now()]);
            CreditEntry::query()->create(['student_id' => $fresh->student_id, 'kind' => 'advance', 'amount' => $fresh->advance,
                'payment_id' => $fresh->id, 'created_by' => $by]);
            $this->use([$fresh->student_id]);
            $this->log('credit.advance_approved', $fresh->student_id, ['receipt' => ['new' => $fresh->receipt_no], 'amount' => ['new' => $this->show($fresh->advance)]]);
        });
    }

    /** Refused extra money is given back: it becomes a refund ready to pay out. */
    public function refuseAdvance(Payment $payment, string $reason, ?int $by): Refund
    {
        return DB::transaction(function () use ($payment, $reason, $by): Refund {
            $this->lockStudent($payment->student_id);
            $fresh = $this->waitingAdvance($payment);
            $fresh->update(['advance_status' => 'refused', 'advance_decided_by' => $by, 'advance_decided_at' => now()]);
            $refund = Refund::query()->create(['student_id' => $fresh->student_id, 'kind' => 'advance', 'payment_id' => $fresh->id, 'amount' => $fresh->advance,
                'reason' => $reason, 'status' => 'approved', 'requested_by' => $by, 'decided_by' => $by, 'decided_at' => now()]);
            $this->log('credit.advance_refused', $fresh->student_id, ['receipt' => ['new' => $fresh->receipt_no], 'amount' => ['new' => $this->show($fresh->advance)],
                'reason' => ['new' => $reason]]);

            return $refund;
        });
    }

    public function requestRefund(Student $student, int $amount, string $reason, ?int $by): Refund
    {
        if ($amount <= 0 || $amount > Money::MAX) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        }

        return DB::transaction(function () use ($student, $amount, $reason, $by): Refund {
            $this->lockStudent($student->id);
            $free = $this->balance($student->id) - $this->reserved($student->id);

            if ($amount > $free) {
                throw ValidationException::withMessages(['amount' => __('The student has :amount of credit that can be given back.', ['amount' => $this->show(max(0, $free))])]);
            }

            $refund = Refund::query()->create(['student_id' => $student->id, 'kind' => 'credit', 'amount' => $amount, 'reason' => $reason,
                'status' => 'waiting', 'requested_by' => $by]);
            $this->log('credit.refund_asked', $student->id, ['amount' => ['new' => $this->show($amount)], 'reason' => ['new' => $reason]]);

            return $refund;
        });
    }

    public function decideRefund(Refund $refund, bool $approve, ?int $by): void
    {
        DB::transaction(function () use ($refund, $approve, $by): void {
            $this->lockStudent($refund->student_id);
            $fresh = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'waiting') {
                throw ValidationException::withMessages(['refund' => __('This was decided already.')]);
            }

            if ($approve && $fresh->amount > $this->balance($fresh->student_id)) {
                throw ValidationException::withMessages(['refund' => __('The student no longer has this much credit.')]);
            }

            $fresh->update(['status' => $approve ? 'approved' : 'refused', 'decided_by' => $by, 'decided_at' => now()]);

            if ($approve) {
                // Taken from the credit book now, so it can no longer pay fees.
                CreditEntry::query()->create(['student_id' => $fresh->student_id, 'kind' => 'refund', 'amount' => -$fresh->amount,
                    'refund_id' => $fresh->id, 'created_by' => $by]);
            } else {
                // Not given back: the credit may pay fees again.
                $this->use([$fresh->student_id]);
            }

            $this->log($approve ? 'credit.refund_approved' : 'credit.refund_refused', $fresh->student_id, ['amount' => ['new' => $this->show($fresh->amount)]]);
        });
    }

    /** The cashier gave the money back. */
    public function markPaid(Refund $refund, string $method, ?string $reference, string $paidOn, ?int $by): void
    {
        $school = $this->school();
        $today = Carbon::now($school->timezone)->toDateString();

        if (! in_array($method, Payment::METHODS, true)) {
            throw ValidationException::withMessages(['method' => __('Choose how it was given back.')]);
        }

        if ($method !== 'cash' && ($reference === null || trim($reference) === '')) {
            throw ValidationException::withMessages(['reference' => __('Enter the bank or mobile money reference.')]);
        }

        if ($paidOn > $today || $paidOn < Carbon::parse($today)->subDays(Payments::BACKDATE_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => __('The date must be today or in the last :days days.', ['days' => Payments::BACKDATE_DAYS])]);
        }

        DB::transaction(function () use ($refund, $method, $reference, $paidOn, $by): void {
            // Cash given back belongs to the cashier's day: a closed day takes none (D111).
            if ($method === 'cash') {
                $this->closings->assertOpen($by, $paidOn, 'paid_on');
            }

            $fresh = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'approved') {
                throw ValidationException::withMessages(['refund' => __('Only an approved refund can be paid out.')]);
            }

            $fresh->update(['status' => 'paid', 'method' => $method, 'reference' => $reference, 'paid_on' => $paidOn, 'paid_by' => $by]);
            $this->log('credit.refund_paid', $fresh->student_id, ['amount' => ['new' => $this->show($fresh->amount)], 'method' => ['new' => $method]]);
        });
    }

    /** Opening credit from the old system (import, owner only). */
    public function opening(Student $student, int $amount, ?int $by): void
    {
        if ($amount <= 0 || $amount > Money::MAX) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        }

        DB::transaction(function () use ($student, $amount, $by): void {
            $this->lockStudent($student->id);
            CreditEntry::query()->create(['student_id' => $student->id, 'kind' => 'opening', 'amount' => $amount, 'created_by' => $by]);
            $this->use([$student->id]);
            $this->log('credit.opening', $student->id, ['amount' => ['new' => $this->show($amount)]]);
        });
    }

    /**
     * A voided payment takes its approved extra money back out of the credit book. Refused when
     * that credit was already used or given back. Call inside the void's transaction.
     */
    public function voidAdvance(Payment $payment, ?int $by): void
    {
        if ($payment->advance_status === 'refused') {
            throw ValidationException::withMessages(['reason' => __('The extra money on this receipt was refused and is being given back. It cannot be voided.')]);
        }

        if ($payment->advance_status !== 'approved') {
            return;
        }

        if ($this->balance($payment->student_id) - $this->reserved($payment->student_id) < $payment->advance) {
            throw ValidationException::withMessages(['reason' => __('The credit from this receipt was already used or given back. It cannot be voided.')]);
        }

        CreditEntry::query()->create(['student_id' => $payment->student_id, 'kind' => 'void', 'amount' => -$payment->advance,
            'payment_id' => $payment->id, 'created_by' => $by]);
    }

    /** Locks the student's row: the one lock every credit step takes first. */
    public function lockStudent(int $studentId): void
    {
        Student::query()->withTrashed()->whereKey($studentId)->lockForUpdate()->first();
    }

    private function waitingAdvance(Payment $payment): Payment
    {
        $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

        if ($fresh->voided_at !== null || $fresh->advance_status !== 'waiting') {
            throw ValidationException::withMessages(['payment' => __('There is no extra money waiting on this receipt.')]);
        }

        return $fresh;
    }

    private function show(int $amount): string
    {
        return Money::format($amount, $this->school()->currency);
    }

    /**
     * @param  array<string, array{old?: mixed, new?: mixed}>  $changes
     */
    private function log(string $action, int $studentId, array $changes): void
    {
        $student = Student::query()->withTrashed()->find($studentId);
        $this->activity->record($action, ['type' => 'student', 'id' => $student?->ulid, 'label' => $student?->activityLabel()], $changes);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
