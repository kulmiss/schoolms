<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Calendar\EthiopianDate;
use App\Settings\SchoolSettings;
use App\Support\Sequences;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Modules\Students\Models\Student;
use RuntimeException;

/**
 * Makes student numbers from the school's format, for example "{CODE}-{YYYY}-{SEQ:4}"
 * -> "HS-2026-0007". {YYYY}/{YY} is the admission year in the school's calendar
 * (Ethiopian schools: the E.C. year). When the format has a year, numbering restarts each year.
 */
final class StudentNumbers
{
    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly Sequences $sequences,
        private readonly CurrentSchool $context,
    ) {}

    public function isManual(): bool
    {
        return $this->settings->get('students.id_mode') === 'manual';
    }

    /** Must run inside the transaction that saves the student. */
    public function next(Carbon $admittedOn): string
    {
        $format = (string) $this->settings->get('students.id_format');
        $school = $this->context->get();
        $year = $this->year($admittedOn, $school === null ? 'gregorian' : $school->calendar);
        $perYear = str_contains($format, '{YYYY}') || str_contains($format, '{YY}');
        $sequence = 'student_no'.($perYear ? ':'.$year : '');

        // A number typed by hand earlier may already use the next value: skip it.
        for ($tries = 0; $tries < 1000; $tries++) {
            $number = $this->render($format, (string) $school?->code, $year, $this->sequences->next($sequence));

            if (! Student::query()->withTrashed()->where('student_no', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('Could not find a free student number.');
    }

    public function render(string $format, string $code, int $year, int $seq): string
    {
        $out = strtr($format, [
            '{CODE}' => $code,
            '{YYYY}' => (string) $year,
            '{YY}' => substr((string) $year, -2),
        ]);

        return (string) preg_replace_callback('/\{SEQ:([3-8])\}/', fn (array $m): string => str_pad((string) $seq, (int) $m[1], '0', STR_PAD_LEFT), $out);
    }

    private function year(Carbon $day, string $calendar): int
    {
        if ($calendar !== 'ethiopian') {
            return (int) $day->format('Y');
        }

        return EthiopianDate::fromGregorian($day)->year;
    }
}
