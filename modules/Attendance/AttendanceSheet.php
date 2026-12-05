<?php

declare(strict_types=1);

namespace Modules\Attendance;

use Illuminate\Support\Collection;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Students\Models\Student;
use Modules\Timetable\Models\TimetableEntry;

/**
 * One attendance list: the day, why it is closed or locked (if it is), the students and their marks.
 *
 * closed: no_year, future, weekend, holiday, wrong_mode, wrong_lesson, cancelled
 * locked (can be seen, not changed): archived, not_yours, only_today
 */
final readonly class AttendanceSheet
{
    /**
     * @param  Collection<int, Student>  $students
     * @param  Collection<int, AttendanceRecord>  $records  student id => record
     */
    public function __construct(
        public Section $section,
        public string $mode,
        public string $date,
        public ?string $closed,
        public ?string $locked,
        public ?AcademicYear $year,
        public ?AttendanceSession $session,
        public Collection $students,
        public Collection $records,
        public ?TimetableEntry $entry,
    ) {}
}
