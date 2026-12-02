<?php

declare(strict_types=1);

namespace Modules\Certificates;

use App\Models\School;
use App\Schools\SchoolDates;
use Modules\Academic\Models\AcademicYear;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * The words in curly brackets a template may use, e.g. {student_name}. Values are plain
 * text: the paper layouts escape them, so a name can never add HTML.
 */
final class Placeholders
{
    public const KEYS = [
        'student_name', 'first_name', 'last_name', 'student_number', 'date_of_birth',
        'class', 'section', 'year', 'admitted_on', 'left_on',
        'he_she', 'He_She', 'him_her', 'his_her', 'His_Her',
        'school_name', 'today', 'number',
    ];

    private const PATTERN = '/\{([^{}]*)\}/';

    /**
     * Placeholders in the text that do not exist (shown to the person as they typed them).
     *
     * @return list<string>
     */
    public static function unknown(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $found);

        return array_values(array_unique(array_filter($found[1], fn (string $key): bool => ! in_array($key, self::KEYS, true))));
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback(self::PATTERN, fn (array $m): string => $values[$m[1]] ?? $m[0], $text);
    }

    /**
     * The values for one student on the day the paper is given.
     *
     * @return array<string, string>
     */
    public static function values(School $school, Student $student, string $issuedOn, string $number): array
    {
        $place = self::place($student);
        $year = $place === null ? null : AcademicYear::query()->find($place->academic_year_id);
        $day = fn (?string $iso): string => $iso === null ? '—' : SchoolDates::day($school, $iso);
        [$he, $him, $his] = match ($student->gender) {
            'female' => ['she', 'her', 'her'],
            'male' => ['he', 'him', 'his'],
            default => [__('he or she'), __('him or her'), __('his or her')],
        };

        return [
            'student_name' => $student->fullName(),
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'student_number' => $student->student_no,
            'date_of_birth' => $day($student->date_of_birth?->toDateString()),
            'class' => $place?->section?->schoolClass->name ?? '—',
            'section' => $place === null ? '—' : Enrollments::sectionLabel($place->section),
            'year' => $year->name ?? '—',
            'admitted_on' => $day($student->admitted_on->toDateString()),
            'left_on' => $day($student->left_on?->toDateString()),
            'he_she' => $he,
            'He_She' => mb_strtoupper(mb_substr($he, 0, 1)).mb_substr($he, 1),
            'him_her' => $him,
            'his_her' => $his,
            'His_Her' => mb_strtoupper(mb_substr($his, 0, 1)).mb_substr($his, 1),
            'school_name' => $school->name,
            'today' => $day($issuedOn),
            'number' => $number,
        ];
    }

    /** Where the student is now: the open place in the current year, else the latest place. */
    private static function place(Student $student): ?Enrollment
    {
        $current = Enrollments::currentYear();
        $open = $current === null ? null : Enrollments::open($student, $current);

        return $open ?? Enrollment::query()->with('section.schoolClass')->where('student_id', $student->id)
            ->orderByDesc('starts_on')->orderByDesc('id')->first();
    }
}
