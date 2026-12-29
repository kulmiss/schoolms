<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Carbon\CarbonImmutable;
use IntlCalendar;
use RuntimeException;

/**
 * Keeps the demo's school years current. The demo is written for the 2026/2027 school year;
 * the live demo is rebuilt every night for years, so from 11 September 2027 on (the last of the
 * demo schools' first days) every date moves on by whole years. Fixed holidays keep their day;
 * Easter, Ethiopian Easter and the two Eids are worked out again for the new year.
 */
final class DemoYear
{
    /** The demo data is written for school years starting in this year. */
    public const BASE = 2026;

    /** A new demo school year starts on this day (MM-DD): the latest first day of the demo schools. */
    private const ROLL_OVER = '09-11';

    public function __construct(public readonly int $shift) {}

    public static function forToday(): self
    {
        return self::for(CarbonImmutable::today());
    }

    public static function for(CarbonImmutable $today): self
    {
        $startYear = $today->format('m-d') >= self::ROLL_OVER ? (int) $today->format('Y') : (int) $today->format('Y') - 1;

        return new self($startYear - self::BASE);
    }

    /** A demo date ("2026-10-20") in today's school years. */
    public function date(string $date): string
    {
        return $this->shift === 0 ? $date : CarbonImmutable::parse($date)->addYearsNoOverflow($this->shift)->toDateString();
    }

    /** "2025/2026" → "2026/2027"; "2019 E.C." → "2020 E.C." */
    public function name(string $name): string
    {
        return $this->shift === 0 ? $name : (string) preg_replace_callback('/\d{4}/', fn (array $m): string => (string) ((int) $m[0] + $this->shift), $name);
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $year  name, first day, last day
     * @return array{0: string, 1: string, 2: string}
     */
    public function year(array $year): array
    {
        return [$this->name($year[0]), $this->date($year[1]), $this->date($year[2])];
    }

    /**
     * Holidays: name, first day, last day, and optionally what they hang on ("easter",
     * "orthodox-easter", "eid-fitr", "eid-adha"). Those keep the same days around the feast.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $holidays
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function holidays(array $holidays): array
    {
        $out = [];

        foreach ($holidays as $holiday) {
            [$name, $from, $to] = $holiday;
            $anchor = $holiday[3] ?? null;

            if ($this->shift === 0 || $anchor === null) {
                $out[] = [$name, $this->date($from), $this->date($to)];

                continue;
            }

            $baseYear = (int) substr($from, 0, 4);
            $feast = self::feast($anchor, $baseYear);
            $newFeast = self::feast($anchor, $baseYear + $this->shift);
            $before = (int) CarbonImmutable::parse($from)->diffInDays($feast, false);
            $after = (int) $feast->diffInDays(CarbonImmutable::parse($to), false);
            $out[] = [$name, $newFeast->subDays($before)->toDateString(), $newFeast->addDays($after)->toDateString()];
        }

        return $out;
    }

    /** The feast day in a Gregorian year. */
    public static function feast(string $anchor, int $year): CarbonImmutable
    {
        return match ($anchor) {
            'easter' => self::westernEaster($year),
            'orthodox-easter' => self::orthodoxEaster($year),
            'eid-fitr' => self::islamic($year, 9, 1),
            'eid-adha' => self::islamic($year, 11, 10),
            default => throw new RuntimeException("Unknown holiday anchor [$anchor]."),
        };
    }

    /** Easter Sunday (Gregorian computus, "Anonymous" algorithm). */
    public static function westernEaster(int $y): CarbonImmutable
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($y, $month, $day) ?? throw new RuntimeException('Bad date.');
    }

    /** Orthodox (Ethiopian) Easter: the Julian computus, shown in the Gregorian calendar (1900–2099). */
    public static function orthodoxEaster(int $y): CarbonImmutable
    {
        $a = $y % 4;
        $b = $y % 7;
        $c = $y % 19;
        $d = (19 * $c + 15) % 30;
        $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;

        return (CarbonImmutable::create($y, $month, $day) ?? throw new RuntimeException('Bad date.'))->addDays(13);
    }

    /**
     * The first day in Gregorian year $y with this Islamic (Umm al-Qura) month (0-based) and day.
     */
    public static function islamic(int $y, int $month, int $day): CarbonImmutable
    {
        $calendar = IntlCalendar::createInstance('UTC', 'en_US@calendar=islamic-umalqura');
        $date = CarbonImmutable::create($y, 1, 1, 0, 0, 0, 'UTC') ?? throw new RuntimeException('Bad year.');

        for (; $date->year === $y; $date = $date->addDay()) {
            $calendar->setTime($date->getTimestamp() * 1000.0);

            if ($calendar->get(IntlCalendar::FIELD_MONTH) === $month && $calendar->get(IntlCalendar::FIELD_DATE) === $day) {
                return CarbonImmutable::create($date->year, $date->month, $date->day) ?? throw new RuntimeException('Bad date.');
            }
        }

        throw new RuntimeException("No such Islamic date in $y.");
    }
}
