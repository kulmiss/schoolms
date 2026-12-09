<?php

declare(strict_types=1);

namespace App\Calendar;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Ethiopian calendar (Amete Mihret) date. 13 months: 12 x 30 days + Pagume (5 or 6 days).
 * A year Y is a leap year when Y % 4 === 3 (Pagume has 6 days).
 *
 * Dates are always STORED as Gregorian; this class converts for display and input.
 * Pure integer maths (Julian Day Number), no PHP calendar extension needed.
 */
final readonly class EthiopianDate
{
    /** Julian Day Number of the day before Meskerem 1, year 1 (Amete Mihret epoch, 1723856 + 365). */
    private const EPOCH = 1723856;

    public function __construct(
        public int $year,
        public int $month,
        public int $day,
    ) {
        if ($month < 1 || $month > 13 || $day < 1 || $day > self::daysInMonth($year, $month)) {
            throw new InvalidArgumentException("Invalid Ethiopian date $year-$month-$day.");
        }
    }

    public static function isLeapYear(int $year): bool
    {
        return (($year % 4) + 4) % 4 === 3;
    }

    public static function daysInMonth(int $year, int $month): int
    {
        if ($month < 1 || $month > 13) {
            throw new InvalidArgumentException("Month $month does not exist.");
        }

        return $month === 13 ? (self::isLeapYear($year) ? 6 : 5) : 30;
    }

    public static function fromGregorian(DateTimeInterface $date): self
    {
        $jdn = self::gregorianToJdn((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));

        return self::fromJdn($jdn);
    }

    public function toGregorian(): CarbonImmutable
    {
        [$y, $m, $d] = self::jdnToGregorian($this->toJdn());

        return CarbonImmutable::create($y, $m, $d, 0, 0, 0, 'UTC') ?? throw new InvalidArgumentException('Date out of range.');
    }

    public function toJdn(): int
    {
        return (self::EPOCH + 365) + 365 * ($this->year - 1) + intdiv($this->year, 4) + 30 * $this->month + $this->day - 31;
    }

    public static function fromJdn(int $jdn): self
    {
        $r = self::mod($jdn - self::EPOCH, 1461);
        $n = self::mod($r, 365) + 365 * intdiv($r, 1460);
        $year = 4 * intdiv($jdn - self::EPOCH - $r, 1461) + intdiv($r, 365) - intdiv($r, 1460);

        return new self($year, intdiv($n, 30) + 1, self::mod($n, 30) + 1);
    }

    /**
     * "Money month" bounds (D10): 12 months; Pagume is added to month 12 (Nehase).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} first and last Gregorian day
     */
    public static function moneyMonth(int $year, int $month): array
    {
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Money months are 1 to 12.');
        }

        $start = (new self($year, $month, 1))->toGregorian();
        $end = $month === 12
            ? (new self($year, 13, self::daysInMonth($year, 13)))->toGregorian()
            : (new self($year, $month, 30))->toGregorian();

        return [$start, $end];
    }

    public function format(): string
    {
        return sprintf('%02d/%02d/%04d', $this->day, $this->month, $this->year);
    }

    private static function gregorianToJdn(int $y, int $m, int $d): int
    {
        $a = intdiv(14 - $m, 12);
        $yy = $y + 4800 - $a;
        $mm = $m + 12 * $a - 3;

        return $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function jdnToGregorian(int $jdn): array
    {
        $a = $jdn + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        return [100 * $b + $d - 4800 + intdiv($m, 10), $m + 3 - 12 * intdiv($m, 10), $e - intdiv(153 * $m + 2, 5) + 1];
    }

    private static function mod(int $a, int $b): int
    {
        return (($a % $b) + $b) % $b;
    }
}
