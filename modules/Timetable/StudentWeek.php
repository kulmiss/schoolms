<?php

declare(strict_types=1);

namespace Modules\Timetable;

use App\Models\School;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;
use Modules\Timetable\Models\TimetableEntry;

/**
 * One student's lessons this school year: the timetable of the section they are in now, without the
 * electives they do not take. Days follow the school's week (weekend left out). weekday: 0 = Sunday.
 */
final class StudentWeek
{
    /**
     * @return list<array{weekday: int, lessons: list<array{period: string, starts_at: string, ends_at: string, subject: string, teacher: string|null}>}>
     */
    public function days(School $school, Student $student): array
    {
        $year = Enrollments::currentYear();
        $place = $year === null ? null : Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->first();

        if ($year === null || $place === null) {
            return [];
        }

        $section = Section::query()->findOrFail($place->section_id);
        $electives = ClassSubject::query()->where('class_id', $section->class_id)->where('is_elective', true)->pluck('subject_id')->map(intval(...))->all();
        $taken = StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->pluck('subject_id')->map(intval(...))->all();
        $entries = TimetableEntry::query()->with(['period', 'subject', 'teacher.user'])->where('academic_year_id', $year->id)
            ->where('section_id', $section->id)->get()
            ->filter(fn (TimetableEntry $e): bool => ! in_array($e->subject_id, $electives, true) || in_array($e->subject_id, $taken, true));
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $weekday = ($school->week_start + $i) % 7;

            if (in_array($weekday, $school->weekend_days ?? [], true)) {
                continue;
            }

            $lessons = $entries->where('weekday', $weekday)->sortBy(fn (TimetableEntry $e): string => (string) $e->period?->starts_at)
                ->map(fn (TimetableEntry $e): array => ['period' => (string) $e->period?->name, 'starts_at' => (string) $e->period?->starts_at,
                    'ends_at' => (string) $e->period?->ends_at, 'subject' => (string) $e->subject?->name,
                    'teacher' => $e->teacher?->user === null ? null : (string) $e->teacher->user->name])
                ->all();
            $lessons = array_values($lessons);
            $days[] = ['weekday' => $weekday, 'lessons' => $lessons];
        }

        return $days;
    }
}
