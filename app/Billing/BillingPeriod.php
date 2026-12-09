<?php

declare(strict_types=1);

namespace App\Billing;

use Carbon\CarbonImmutable;

/**
 * Billing periods (brief): monthly, per term (fixed 4 months) and yearly.
 * Prices (docs/plan/names-and-pricing.md): term = 4 × monthly − 5%, yearly = 10 × monthly.
 */
final class BillingPeriod
{
    public const MONTHLY = 'monthly';

    public const TERM = 'term';

    public const YEARLY = 'yearly';

    public const ALL = [self::MONTHLY, self::TERM, self::YEARLY];

    private const MONTHS = [self::MONTHLY => 1, self::TERM => 4, self::YEARLY => 12];

    public static function months(string $period): int
    {
        return self::MONTHS[$period] ?? throw new \InvalidArgumentException("Unknown billing period [$period].");
    }

    /** The price of one period from the monthly price, in US cents (half a cent rounds up). */
    public static function price(int $monthly, string $period): int
    {
        return match ($period) {
            self::MONTHLY => $monthly,
            self::TERM => intdiv($monthly * 4 * 95 + 50, 100),
            self::YEARLY => $monthly * 10,
            default => throw new \InvalidArgumentException("Unknown billing period [$period]."),
        };
    }

    /**
     * The last day of a period that starts on $start: 1 Jan → 31 Jan, 15 Mar (term) → 14 Jul.
     * A start late in a long month never spills into the month after next (31 Jan → 27 Feb).
     */
    public static function lastDay(CarbonImmutable $start, string $period): CarbonImmutable
    {
        return $start->addMonthsNoOverflow(self::months($period))->subDay();
    }
}
