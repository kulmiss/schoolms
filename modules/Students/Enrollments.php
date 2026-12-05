<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Activity\ActivityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;

/**
 * Puts students in sections. History is kept: a move ends the old row (the day before)
 * and starts a new one. A change on the same start day is a correction of that row.
 */
final class Enrollments
{
    public function __construct(private readonly ActivityLog $activity) {}

    public static function currentYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first();
    }

    /** The section a student is in now (open row in the year). */
    public static function open(Student $student, AcademicYear $year): ?Enrollment
    {
        return Enrollment::query()
            ->with(['section.schoolClass', 'branch'])
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->whereNull('ends_on')
            ->first();
    }

    public function enroll(Student $student, Section $section, AcademicYear $year, string $startsOn): Enrollment
    {
        if ($student->status !== 'active') {
            throw ValidationException::withMessages(['section' => __('Only active students can be put in a section.')]);
        }

        if ($year->isArchived()) {
            throw ValidationException::withMessages(['year' => __('This year is archived (read-only).')]);
        }

        if ($startsOn < $year->starts_on->toDateString() || $startsOn > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('The date must be inside the school year.')]);
        }

        $class = $section->schoolClass;

        if ($class === null || $class->trashed()) {
            throw ValidationException::withMessages(['section' => __('Unknown section.')]);
        }

        return DB::transaction(function () use ($student, $section, $year, $startsOn, $class): Enrollment {
            $open = self::open($student, $year);

            if ($open !== null && $open->section_id === $section->id) {
                return $open;
            }

            $this->assertRoom($section, $startsOn);
            $before = $open === null ? null : $this->describe($open);

            if ($open !== null && $startsOn <= $open->starts_on->toDateString()) {
                if ($startsOn < $open->starts_on->toDateString()) {
                    throw ValidationException::withMessages(['starts_on' => __('A move cannot start before the current section started.')]);
                }

                // Same start day: a correction, not a move.
                $open->update(['section_id' => $section->id, 'branch_id' => $section->branch_id]);
                $row = $open;
                $action = 'student.enrollment_corrected';
            } else {
                $open?->update(['ends_on' => Carbon::parse($startsOn)->subDay()->toDateString()]);
                $row = Enrollment::query()->create([
                    'student_id' => $student->id,
                    'academic_year_id' => $year->id,
                    'section_id' => $section->id,
                    'branch_id' => $section->branch_id,
                    'starts_on' => $startsOn,
                ]);
                $action = $open === null ? 'student.enrolled' : 'student.moved';
            }

            // Electives that the new class does not offer are dropped.
            $offered = ClassSubject::query()->where('class_id', $class->id)->where('is_elective', true)->pluck('subject_id')->all();
            StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
                ->whereNotIn('subject_id', $offered)->delete();

            $this->activity->record($action, ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], [
                'section' => ['old' => $before, 'new' => $this->describe($row->load(['section.schoolClass', 'branch']))],
                'starts_on' => ['new' => $startsOn],
                'year' => ['new' => $year->name],
            ]);

            return $row;
        });
    }

    /** Ends every open row (a student leaves the school). */
    public function endAll(Student $student, string $on): void
    {
        Enrollment::query()->where('student_id', $student->id)->whereNull('ends_on')->get()
            ->each(function (Enrollment $row) use ($on): void {
                // A row that starts after the leaving day never really happened.
                $row->update(['ends_on' => max($on, $row->starts_on->toDateString())]);
            });
    }

    private function assertRoom(Section $section, string $on): void
    {
        if ($section->capacity === null) {
            return;
        }

        $taken = Enrollment::query()->where('section_id', $section->id)->whereNull('ends_on')->where('starts_on', '<=', $on)->count();

        if ($taken >= $section->capacity) {
            throw ValidationException::withMessages(['section' => __('This section is full (:max students).', ['max' => (string) $section->capacity])]);
        }
    }

    /** "Grade 4 A" (the class name is part of the name people know). */
    public static function sectionLabel(?Section $section): string
    {
        if ($section === null) {
            return '';
        }

        $class = $section->schoolClass;

        return trim(($class === null ? '' : $class->name).' '.$section->name);
    }

    private function describe(Enrollment $row): string
    {
        return self::sectionLabel($row->section).($row->branch !== null ? ' · '.$row->branch->name : '');
    }
}
