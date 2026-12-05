<?php

declare(strict_types=1);

namespace Tests\Unit\Billing;

use App\Billing\BillingPdf;
use App\Billing\BillingPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BillingPeriodTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function prices(): iterable
    {
        // docs/plan/names-and-pricing.md: term = 4 × monthly − 5%, yearly = 10 × monthly.
        yield 'monthly is the list price' => [2500, 'monthly', 2500];
        yield 'term, Basic C' => [2500, 'term', 9500];
        yield 'term, Pro C' => [6900, 'term', 26220];
        yield 'term, Pro A' => [24900, 'term', 94620];
        yield 'yearly, Pro C' => [6900, 'yearly', 69000];
        yield 'yearly, Basic A' => [9900, 'yearly', 99000];
        // Cents that do not divide evenly: 3.8 → 4, 7.6 → 8, 11.4 → 11.
        yield 'term of 1 cent' => [1, 'term', 4];
        yield 'term of 2 cents' => [2, 'term', 8];
        yield 'term of 3 cents' => [3, 'term', 11];
    }

    #[DataProvider('prices')]
    public function test_period_prices(int $monthly, string $period, int $expected): void
    {
        $this->assertSame($expected, BillingPeriod::price($monthly, $period));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function lastDays(): iterable
    {
        yield 'a month' => ['2027-01-01', 'monthly', '2027-01-31'];
        yield 'a month from the 15th' => ['2027-01-15', 'monthly', '2027-02-14'];
        yield 'from 31 Jan never spills into March' => ['2027-01-31', 'monthly', '2027-02-27'];
        yield 'from 31 Jan in a leap year' => ['2028-01-31', 'monthly', '2028-02-28'];
        yield 'a term is 4 months' => ['2027-03-15', 'term', '2027-07-14'];
        yield 'a year' => ['2027-01-01', 'yearly', '2027-12-31'];
        yield 'a year from 29 Feb' => ['2028-02-29', 'yearly', '2029-02-27'];
        yield 'across the new year' => ['2026-12-10', 'monthly', '2027-01-09'];
    }

    #[DataProvider('lastDays')]
    public function test_last_paid_day(string $start, string $period, string $expected): void
    {
        $this->assertSame($expected, BillingPeriod::lastDay(CarbonImmutable::parse($start), $period)->toDateString());
    }

    public function test_months_per_period(): void
    {
        $this->assertSame([1, 4, 12], array_map(BillingPeriod::months(...), BillingPeriod::ALL));
    }

    public function test_an_unknown_period_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BillingPeriod::price(100, 'weekly');
    }

    public function test_an_unknown_period_has_no_length(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BillingPeriod::months('weekly');
    }

    public function test_tax_rates_are_written_without_extra_zeros(): void
    {
        $this->assertSame(['15%', '12.5%', '7.25%', '0.05%', '0%', '10.1%', '50%'], array_map(BillingPdf::percent(...), [1500, 1250, 725, 5, 0, 1010, 5000]));
    }
}
