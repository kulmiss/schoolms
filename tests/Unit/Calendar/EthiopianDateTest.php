<?php

declare(strict_types=1);

namespace Tests\Unit\Calendar;

use App\Calendar\EthiopianDate;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EthiopianDateTest extends TestCase
{
    /**
     * Known pairs: [E.C. y, m, d, Gregorian Y-m-d].
     *
     * @return iterable<string, array{int, int, int, string}>
     */
    public static function knownDates(): iterable
    {
        yield 'Ethiopian millennium' => [2000, 1, 1, '2007-09-12'];
        yield 'Ginbot 20, 1983' => [1983, 9, 20, '1991-05-28'];
        yield 'New year 2016 (after a leap Pagume)' => [2016, 1, 1, '2023-09-12'];
        yield 'Pagume 6, 2015 (leap day)' => [2015, 13, 6, '2023-09-11'];
        yield 'New year 2017' => [2017, 1, 1, '2024-09-11'];
        yield 'Pagume 5, 2016' => [2016, 13, 5, '2024-09-10'];
        yield 'New year 2018' => [2018, 1, 1, '2025-09-11'];
        yield 'New year 2019' => [2019, 1, 1, '2026-09-11'];
    }

    #[DataProvider('knownDates')]
    public function test_known_dates_convert_both_ways(int $y, int $m, int $d, string $gregorian): void
    {
        $this->assertSame($gregorian, (new EthiopianDate($y, $m, $d))->toGregorian()->toDateString());

        $back = EthiopianDate::fromGregorian(CarbonImmutable::parse($gregorian));
        $this->assertSame([$y, $m, $d], [$back->year, $back->month, $back->day]);
    }

    public function test_every_day_for_120_years_round_trips_and_moves_by_one(): void
    {
        $day = CarbonImmutable::parse('1950-01-01');
        $previous = EthiopianDate::fromGregorian($day);

        for ($i = 0; $i < 365 * 120; $i++) {
            $day = $day->addDay();
            $ethiopian = EthiopianDate::fromGregorian($day);

            $this->assertSame($day->toDateString(), $ethiopian->toGregorian()->toDateString());
            $this->assertSame($previous->toJdn() + 1, $ethiopian->toJdn());
            $previous = $ethiopian;
        }
    }

    public function test_leap_years_and_month_lengths(): void
    {
        $this->assertTrue(EthiopianDate::isLeapYear(2015));
        $this->assertFalse(EthiopianDate::isLeapYear(2016));
        $this->assertSame(6, EthiopianDate::daysInMonth(2015, 13));
        $this->assertSame(5, EthiopianDate::daysInMonth(2016, 13));
        $this->assertSame(30, EthiopianDate::daysInMonth(2016, 4));
    }

    public function test_impossible_dates_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new EthiopianDate(2016, 13, 6);
    }

    public function test_money_month_12_includes_pagume(): void
    {
        [$start, $end] = EthiopianDate::moneyMonth(2015, 12);
        $this->assertSame('2023-08-07', $start->toDateString());
        $this->assertSame('2023-09-11', $end->toDateString());
        $this->assertSame(36, (int) $start->diffInDays($end) + 1);

        [$start, $end] = EthiopianDate::moneyMonth(2016, 1);
        $this->assertSame('2023-09-12', $start->toDateString());
        $this->assertSame('2023-10-11', $end->toDateString());
    }

    public function test_money_months_cover_the_year_without_gaps(): void
    {
        $expectedStart = (new EthiopianDate(2016, 1, 1))->toGregorian();

        for ($month = 1; $month <= 12; $month++) {
            [$start, $end] = EthiopianDate::moneyMonth(2016, $month);
            $this->assertSame($expectedStart->toDateString(), $start->toDateString());
            $expectedStart = $end->addDay();
        }

        $this->assertSame((new EthiopianDate(2017, 1, 1))->toGregorian()->toDateString(), $expectedStart->toDateString());
    }
}
