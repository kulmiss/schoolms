<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Models\Membership;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Models\CashierClosing;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;

/**
 * Cashier daily closing (D110–D112). The cashier counts the cash; the system knows what was
 * expected: cash receipts (not void) minus cash given back that day by that cashier. A closed day
 * is locked for that cashier until the accountant or owner reopens it.
 */
final class Closings
{
    public function __construct(
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * What a cashier's day holds right now.
     *
     * @return array{receipts: int, cash: int, bank: int, mobile: int, cash_out: int, expected_cash: int}
     */
    public function totals(int $membershipId, string $day): array
    {
        $byMethod = Payment::query()->where('received_by', $membershipId)->whereDate('paid_on', $day)->whereNull('voided_at')
            ->selectRaw('method, count(*) as n, sum(amount) as total')->groupBy('method')->get()->keyBy('method');
        $sum = fn (string $method): int => (int) ($byMethod->get($method)?->getAttribute('total') ?? 0);
        $cashOut = (int) Refund::query()->where('paid_by', $membershipId)->whereDate('paid_on', $day)->where('status', 'paid')
            ->where('method', 'cash')->sum('amount');

        return ['receipts' => (int) $byMethod->sum(fn (Payment $p): int => (int) $p->getAttribute('n')), 'cash' => $sum('cash'),
            'bank' => $sum('bank'), 'mobile' => $sum('mobile'), 'cash_out' => $cashOut, 'expected_cash' => $sum('cash') - $cashOut];
    }

    /** The cashier's active (not reopened) closing of that day, if any. */
    public function active(int $membershipId, string $day): ?CashierClosing
    {
        return CashierClosing::query()->where('membership_id', $membershipId)->whereDate('day', $day)->whereNull('reopened_at')->first();
    }

    /**
     * Stops money steps on a day the cashier closed (D111). Call inside the money step's
     * transaction: it locks the cashier's membership, so closing and taking money never cross.
     */
    public function assertOpen(?int $membershipId, string $day, string $field): void
    {
        if ($membershipId === null) {
            return;
        }

        Membership::query()->whereKey($membershipId)->lockForUpdate()->first();

        if ($this->active($membershipId, $day) !== null) {
            throw ValidationException::withMessages([$field => __('You closed this day. Ask the accountant to reopen it.')]);
        }
    }

    public function close(int $membershipId, string $day, int $counted, ?string $reason): CashierClosing
    {
        $school = $this->school();
        $today = Carbon::now($school->timezone)->toDateString();

        if ($day > $today || $day < Carbon::parse($today)->subDays(Payments::BACKDATE_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['day' => __('The date must be today or in the last :days days.', ['days' => Payments::BACKDATE_DAYS])]);
        }

        if ($counted < 0 || $counted > Money::MAX) {
            throw ValidationException::withMessages(['counted' => __('Enter the cash counted, like 2500.00 (no commas).')]);
        }

        return DB::transaction(function () use ($membershipId, $day, $counted, $reason, $school): CashierClosing {
            Membership::query()->whereKey($membershipId)->lockForUpdate()->first();

            if ($this->active($membershipId, $day) !== null) {
                throw ValidationException::withMessages(['day' => __('This day is already closed.')]);
            }

            $totals = $this->totals($membershipId, $day);
            $difference = $counted - $totals['expected_cash'];

            if ($difference !== 0 && ($reason === null || trim($reason) === '')) {
                throw ValidationException::withMessages(['reason' => __('The cash is :kind by :amount. Write why.', [
                    'kind' => $difference < 0 ? __('short') : __('over'), 'amount' => Money::format(abs($difference), $school->currency)])]);
            }

            $closing = CashierClosing::query()->create(['membership_id' => $membershipId, 'day' => $day, 'receipts' => $totals['receipts'],
                'expected_cash' => $totals['expected_cash'], 'counted_cash' => $counted, 'difference' => $difference, 'bank' => $totals['bank'],
                'mobile' => $totals['mobile'], 'cash_out' => $totals['cash_out'], 'reason' => $difference === 0 ? null : trim((string) $reason),
                'closed_at' => now()]);
            $this->activity->record('closing.closed', $this->subject($closing), ['day' => ['new' => $day],
                'counted' => ['new' => Money::format($counted, $school->currency)], 'difference' => ['new' => Money::format($difference, $school->currency)]]);

            return $closing;
        });
    }

    public function reopen(CashierClosing $closing, string $reason, ?int $by): void
    {
        DB::transaction(function () use ($closing, $reason, $by): void {
            Membership::query()->whereKey($closing->membership_id)->lockForUpdate()->first();
            $fresh = CashierClosing::query()->whereKey($closing->id)->lockForUpdate()->firstOrFail();

            if ($fresh->reopened_at !== null) {
                throw ValidationException::withMessages(['reason' => __('This day is already open again.')]);
            }

            $fresh->update(['reopened_by' => $by, 'reopened_at' => now(), 'reopen_reason' => $reason]);
            $this->activity->record('closing.reopened', $this->subject($fresh), ['day' => ['new' => $fresh->day->toDateString()],
                'reason' => ['new' => $reason]]);
        });
    }

    /**
     * @return array{type: string, id: string, label: string}
     */
    private function subject(CashierClosing $closing): array
    {
        $name = Membership::query()->with('user')->find($closing->membership_id)?->user->name ?? '';

        return ['type' => 'cashier_closing', 'id' => $closing->ulid, 'label' => trim($name.' · '.$closing->day->toDateString())];
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
