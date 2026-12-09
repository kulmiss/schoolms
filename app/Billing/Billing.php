<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Mail\SendBillingMail;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\User;
use App\Platform\PlatformAudit;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Our billing of schools (brief + D164). Schools pay outside the system; Super Admin activates
 * or renews a plan by hand. Each activation makes an unpaid invoice (emailed to the school
 * owner as a PDF); marking it paid makes a receipt. All money is in US cents.
 */
final class Billing
{
    /** Days a school keeps its plan after the last paid day (brief: 7-day grace). */
    public const GRACE_DAYS = 7;

    /** Reminders before the last paid day (D164). */
    public const REMINDERS = [14, 7, 1];

    /** Most extra packs on one invoice (500 students each: 100,000 students). */
    public const MAX_PACKS = 200;

    public function __construct(
        private readonly PriceRegions $regions,
        private readonly PlatformSettings $settings,
        private readonly PlatformCounters $counters,
        private readonly PlatformAudit $audit,
        private readonly CurrentSchool $context,
    ) {}

    /** Today in the school's time zone, as a plain date. */
    public static function today(School $school): CarbonImmutable
    {
        return CarbonImmutable::parse(now($school->timezone)->toDateString());
    }

    /**
     * The first day of a new period. Renewing the same plan with the same packs continues after
     * the last paid day (also during the grace days); anything else starts today (Q-billing-1).
     */
    public function nextStart(School $school, Plan $plan, int $packs): CarbonImmutable
    {
        $today = self::today($school);
        $ends = $school->plan_ends_on === null ? null : CarbonImmutable::parse($school->plan_ends_on->toDateString());

        if ($school->plan_id === $plan->id && $ends !== null && (int) $school->plan_packs === $packs
            && $ends->addDays(self::GRACE_DAYS)->gte($today)) {
            return $ends->addDay();
        }

        return $today;
    }

    /**
     * What one period costs for this school (its country's price region).
     *
     * @return array{region: string, lines: list<array{label: string, quantity: int, unit: int, amount: int}>, subtotal: int, tax_rate: int, tax_name: string|null, tax: int, total: int}
     */
    public function quote(School $school, Plan $plan, string $period, int $packs): array
    {
        if ($school->is_demo) {
            throw ValidationException::withMessages(['plan' => __('The demo school is not billed.')]);
        }

        $region = $this->regions->of($school->country);
        $monthly = $plan->monthlyPrice($region);

        if ($monthly === null || ! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => __('This plan cannot be bought.')]);
        }

        if (! in_array($period, BillingPeriod::ALL, true)) {
            throw ValidationException::withMessages(['period' => __('Choose monthly, per term or yearly.')]);
        }

        $pack = $plan->packPrice($region);

        if ($packs < 0 || $packs > self::MAX_PACKS || ($packs > 0 && $pack === null)) {
            throw ValidationException::withMessages(['packs' => __('This plan has no extra student packs.')]);
        }

        $unit = BillingPeriod::price($monthly, $period);
        $lines = [['label' => (string) __(':plan plan, :period', ['plan' => $plan->name, 'period' => self::periodLabel($period)]), 'quantity' => 1, 'unit' => $unit, 'amount' => $unit]];

        if ($packs > 0) {
            $packUnit = BillingPeriod::price($pack, $period);
            $lines[] = ['label' => (string) __('Extra :count students', ['count' => '500']), 'quantity' => $packs, 'unit' => $packUnit, 'amount' => $packUnit * $packs];
        }

        $subtotal = array_sum(array_column($lines, 'amount'));
        $company = $this->settings->company();
        $rate = $company['tax_rate'];
        // Hundredths of a percent: subtotal × rate / 10,000, half a cent rounds up.
        $tax = intdiv($subtotal * $rate + 5000, 10000);

        return [
            'region' => $region,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax_rate' => $rate,
            'tax_name' => $rate > 0 ? ($company['tax_name'] !== '' ? $company['tax_name'] : (string) __('Tax')) : null,
            'tax' => $tax,
            'total' => $subtotal + $tax,
        ];
    }

    /**
     * Activates or renews a paid plan and makes its unpaid invoice (D164).
     */
    public function activate(School $school, Plan $plan, string $period, int $packs, ?User $by, string $reason): PlatformInvoice
    {
        if ($school->status === School::STATUS_CLOSED) {
            abort(409, __('This school is closed.'));
        }

        $invoice = DB::transaction(function () use ($school, $plan, $period, $packs, $by, $reason): PlatformInvoice {
            $locked = School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $quote = $this->quote($locked, $plan, $period, $packs);
            $starts = $this->nextStart($locked, $plan, $packs);
            $ends = BillingPeriod::lastDay($starts, $period);
            $issued = self::today($locked);
            $number = sprintf('INV-%d-%04d', $issued->year, $this->counters->next('invoice:'.$issued->year));
            $old = ['plan' => $locked->plan?->key, 'ends_on' => $locked->plan_ends_on?->toDateString(), 'status' => $locked->status];

            $locked->forceFill([
                'plan_id' => $plan->id,
                'billing_period' => $period,
                'plan_ends_on' => $ends->toDateString(),
                'plan_packs' => $packs,
                'plan_reminded' => null,
            ]);

            if ($locked->billing_lapsed_at !== null) {
                // The school was read-only because its plan ran out: paying opens it again.
                if ($locked->status === School::STATUS_READ_ONLY) {
                    $locked->status = School::STATUS_ACTIVE;
                }

                $locked->billing_lapsed_at = null;
            }

            $locked->save();
            $owner = $locked->owner;

            $invoice = $this->context->runAs($locked, fn (): PlatformInvoice => PlatformInvoice::query()->create([
                'number' => $number,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'region' => $quote['region'],
                'period' => $period,
                'starts_on' => $starts->toDateString(),
                'ends_on' => $ends->toDateString(),
                'packs' => $packs,
                'lines' => $quote['lines'],
                'subtotal' => $quote['subtotal'],
                'tax_rate' => $quote['tax_rate'],
                'tax_name' => $quote['tax_name'],
                'tax' => $quote['tax'],
                'total' => $quote['total'],
                'currency' => 'USD',
                'seller' => array_diff_key($this->settings->company(), ['tax_rate' => true]),
                'buyer' => [
                    'name' => $locked->name,
                    'code' => $locked->code,
                    'country' => (string) $locked->country,
                    'contact' => (string) ($owner->name ?? ''),
                    'email' => (string) ($owner->email ?? ''),
                ],
                'issued_on' => $issued->toDateString(),
                'due_on' => $starts->max($issued)->toDateString(),
                'status' => PlatformInvoice::UNPAID,
                'issued_by' => $by?->id,
            ]));

            $this->audit->record('billing.activated', $locked, ['type' => 'invoice', 'id' => $invoice->ulid, 'label' => $number], [
                'plan' => ['old' => $old['plan'], 'new' => $plan->key],
                'ends_on' => ['old' => $old['ends_on'], 'new' => $ends->toDateString()],
                'status' => ['old' => $old['status'], 'new' => $locked->status],
                'total' => ['new' => $quote['total']],
                'reason' => ['new' => $reason],
            ]);

            return $invoice;
        });

        SendBillingMail::dispatch($invoice->id, SendBillingMail::INVOICE)->afterCommit();
        $school->refresh();

        return $invoice;
    }

    /** Marks an invoice paid and gives it a receipt number (D164). */
    public function markPaid(PlatformInvoice $invoice, CarbonImmutable $paidOn, string $method, ?string $reference): PlatformInvoice
    {
        $paid = DB::transaction(function () use ($invoice, $paidOn, $method, $reference): PlatformInvoice {
            $row = $this->lock($invoice);

            if ($row->status !== PlatformInvoice::UNPAID) {
                abort(409, __('Only an unpaid invoice can be marked paid.'));
            }

            if ($paidOn->lt(CarbonImmutable::parse($row->issued_on->toDateString()))) {
                throw ValidationException::withMessages(['paid_on' => __('The payment date cannot be before the invoice date.')]);
            }

            if (! in_array($method, PlatformInvoice::METHODS, true)) {
                throw ValidationException::withMessages(['method' => __('Choose how the school paid.')]);
            }

            $row->forceFill([
                'status' => PlatformInvoice::PAID,
                'paid_on' => $paidOn->toDateString(),
                'paid_method' => $method,
                'paid_reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
                'receipt_number' => sprintf('RCT-%d-%04d', $paidOn->year, $this->counters->next('receipt:'.$paidOn->year)),
            ]);
            $this->save($row);

            $this->audit->record('billing.paid', $row->school, ['type' => 'invoice', 'id' => $row->ulid, 'label' => $row->number], [
                'receipt' => ['new' => $row->receipt_number],
                'paid_on' => ['new' => $paidOn->toDateString()],
                'method' => ['new' => $method],
            ]);

            return $row;
        });

        SendBillingMail::dispatch($paid->id, SendBillingMail::RECEIPT)->afterCommit();

        return $paid;
    }

    /** Cancels an unpaid invoice. It stays in the list with its reason; the number is never reused. */
    public function void(PlatformInvoice $invoice, string $reason): PlatformInvoice
    {
        return DB::transaction(function () use ($invoice, $reason): PlatformInvoice {
            $row = $this->lock($invoice);

            if ($row->status !== PlatformInvoice::UNPAID) {
                abort(409, __('Only an unpaid invoice can be voided.'));
            }

            $row->status = PlatformInvoice::VOID;
            $row->voided_at = now();
            $row->void_reason = $reason;
            $this->save($row);

            $this->audit->record('billing.voided', $row->school, ['type' => 'invoice', 'id' => $row->ulid, 'label' => $row->number], [
                'reason' => ['new' => $reason],
            ]);

            return $row;
        });
    }

    public static function periodLabel(string $period): string
    {
        return (string) match ($period) {
            BillingPeriod::TERM => __('per term (4 months)'),
            BillingPeriod::YEARLY => __('yearly'),
            default => __('monthly'),
        };
    }

    private function lock(PlatformInvoice $invoice): PlatformInvoice
    {
        return $this->context->bypass(fn (): PlatformInvoice => PlatformInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail());
    }

    private function save(PlatformInvoice $invoice): void
    {
        $school = $this->context->bypass(fn (): School => School::query()->findOrFail($invoice->school_id));
        $this->context->runAs($school, fn (): bool => $invoice->save());
    }
}
