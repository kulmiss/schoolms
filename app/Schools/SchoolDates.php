<?php

declare(strict_types=1);

namespace App\Schools;

use App\Calendar\EthiopianDate;
use App\Models\School;
use Carbon\CarbonImmutable;

/**
 * A calendar day written the school's way on paper (report cards, certificates):
 * its date format, and in Ethiopian-calendar schools the E.C. date. Same as the screens.
 */
final class SchoolDates
{
    public static function day(School $school, string $isoDay): string
    {
        $date = CarbonImmutable::parse($isoDay);
        [$year, $month, $day] = $school->calendar === 'ethiopian'
            ? (function () use ($date): array {
                $e = EthiopianDate::fromGregorian($date);

                return [$e->year, $e->month, $e->day];
            })()
            : [$date->year, $date->month, $date->day];
        $y = str_pad((string) $year, 4, '0', STR_PAD_LEFT);
        $m = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $d = str_pad((string) $day, 2, '0', STR_PAD_LEFT);
        $text = match ($school->date_format) {
            'MM/DD/YYYY' => "$m/$d/$y",
            'YYYY-MM-DD' => "$y-$m-$d",
            'DD.MM.YYYY' => "$d.$m.$y",
            default => "$d/$m/$y",
        };

        return $school->calendar === 'ethiopian' ? $text.' '.__('E.C.') : $text;
    }
}
