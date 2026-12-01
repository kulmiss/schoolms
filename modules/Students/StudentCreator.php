<?php

declare(strict_types=1);

namespace Modules\Students;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Students\Models\Student;

/**
 * Adds one student: plan limit, student number, record, and the place in a section this year.
 * Used by the "Add student" form and by imports, so both follow the same rules.
 * Must run inside a transaction (numbers and the limit lock rows).
 */
final class StudentCreator
{
    public function __construct(
        private readonly StudentLimit $limit,
        private readonly StudentNumbers $numbers,
        private readonly Enrollments $enrollments,
    ) {}

    /**
     * @param  array<string, mixed>  $data  checked student fields (admitted_on required)
     * @param  bool  $checkLimit  false only when the caller checked the plan limit for many students at once, in the same locked transaction
     * @param  AcademicYear|false|null  $year  the current year when the caller already has it (false = not looked up yet)
     */
    public function create(array $data, ?Section $section, bool $checkLimit = true, AcademicYear|false|null $year = false): Student
    {
        $year = $year === false ? Enrollments::currentYear() : $year;

        if ($section !== null && $year === null) {
            throw ValidationException::withMessages(['section' => __('Add a school year first.')]);
        }

        if ($checkLimit) {
            $this->limit->assertRoomForOne();
        }

        if (! $this->numbers->isManual() || ($data['student_no'] ?? '') === '') {
            $data['student_no'] = $this->numbers->next(Carbon::parse((string) $data['admitted_on']));
        }

        $student = Student::query()->create($data + ['status' => 'active']);

        if ($section !== null) {
            // The place starts on the admission day, but never outside the school year.
            $start = max((string) $data['admitted_on'], $year->starts_on->toDateString());
            $this->enrollments->enroll($student, $section, $year, min($start, $year->ends_on->toDateString()));
        }

        return $student;
    }
}
