<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Plan;
use App\Models\School;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Platform\PlatformAudit;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Runs every hour (each school has its own "today"). For a paid plan with an end date:
 * reminders 14, 7 and 1 days before the last paid day (D164), one note when the grace
 * starts, and after the 7 grace days: Free if the school fits in Free, else read-only (brief).
 * Each step happens once per end date (schools.plan_reminded, schools.billing_lapsed_at).
 */
final class BillingCheck
{
    public const TYPE = 'billing.reminder';

    /** plan_reminded value once the "your plan ended" note is sent. */
    private const ENDED = 0;

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Usage $usage,
        private readonly PlatformAudit $audit,
    ) {}

    /**
     * @return array{reminded: int, to_free: int, read_only: int}
     */
    public function run(): array
    {
        $done = ['reminded' => 0, 'to_free' => 0, 'read_only' => 0];

        School::query()->with('plan')->whereNotNull('plan_ends_on')->whereNull('billing_lapsed_at')->where('is_demo', false)
            ->where('status', School::STATUS_ACTIVE)
            // By id, not by page: a school that drops to Free leaves this list while we walk it.
            ->lazyById(100)
            ->each(function (School $school) use (&$done): void {
                $step = $this->check($school);

                if ($step !== null) {
                    $done[$step]++;
                }
            });

        return $done;
    }

    /**
     * @return 'reminded'|'to_free'|'read_only'|null what was done
     */
    public function check(School $school): ?string
    {
        if ($school->plan_ends_on === null) {
            return null;
        }

        $today = Billing::today($school);
        $ends = CarbonImmutable::parse($school->plan_ends_on->toDateString());
        $daysLeft = (int) $today->diffInDays($ends, false);

        if ($daysLeft < -Billing::GRACE_DAYS) {
            return $this->lapse($school, $ends);
        }

        $step = $daysLeft < 0 ? self::ENDED : $this->reminderFor($daysLeft);

        // A smaller number is a later step: never send the same or an earlier one twice.
        if ($step === null || ($school->plan_reminded !== null && $school->plan_reminded <= $step)) {
            return null;
        }

        $date = $ends->format('j M Y');
        $plan = (string) $school->plan?->name;

        if ($step === self::ENDED) {
            $message = Message::lang('billing.ended_title', 'billing.ended_body', [
                'plan' => $plan, 'date' => $date, 'grace' => $ends->addDays(Billing::GRACE_DAYS)->format('j M Y'),
            ], '/settings/billing');
        } else {
            $message = Message::lang('billing.reminder_title', 'billing.reminder_body', ['plan' => $plan, 'date' => $date], '/settings/billing');
        }

        $this->notifyOwner($school, $message);
        $school->forceFill(['plan_reminded' => $step])->save();

        return 'reminded';
    }

    /** 14 → 14, 10 → 14, 7 → 7, 3 → 7, 1 → 1, 0 (last paid day) → 1, 15 → none. */
    private function reminderFor(int $daysLeft): ?int
    {
        $step = null;

        foreach (Billing::REMINDERS as $days) {
            if ($daysLeft <= $days) {
                $step = $days;
            }
        }

        return $step;
    }

    /**
     * @return 'to_free'|'read_only'
     */
    private function lapse(School $school, CarbonImmutable $ends): string
    {
        $free = Plan::query()->where('key', Plan::FREE)->first();
        $fits = $free !== null && $this->usage->fits($school, $free);
        $oldPlan = $school->plan?->key;

        DB::transaction(function () use ($school, $free, $fits): void {
            if ($fits) {
                $school->forceFill(['plan_id' => $free->id, 'billing_period' => null, 'plan_ends_on' => null, 'plan_packs' => 0, 'plan_reminded' => null])->save();
            } else {
                $school->forceFill(['status' => School::STATUS_READ_ONLY, 'billing_lapsed_at' => now()])->save();
            }
        });

        $this->audit->record('billing.lapsed', $school, ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name], [
            'plan' => ['old' => $oldPlan, 'new' => $fits ? Plan::FREE : $oldPlan],
            'status' => ['old' => School::STATUS_ACTIVE, 'new' => $fits ? School::STATUS_ACTIVE : School::STATUS_READ_ONLY],
            'ended_on' => ['new' => $ends->toDateString()],
        ]);

        $this->notifyOwner($school, $fits
            ? Message::lang('billing.to_free_title', 'billing.to_free_body', [], '/settings/billing')
            : Message::lang('billing.read_only_title', 'billing.read_only_body', [], '/settings/billing'));

        return $fits ? 'to_free' : 'read_only';
    }

    private function notifyOwner(School $school, Message $message): void
    {
        if ($school->owner_id === null) {
            return;
        }

        $this->context->runAs($school, fn (): int => app(Notifier::class)->send(self::TYPE, [$school->owner_id], $message));
    }
}
