<?php

declare(strict_types=1);

namespace Modules\Attendance;

use App\Activity\ActivityLog;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * A student's card scanned at the gate (or by a teacher): present, or late after the
 * school's time. The first mark of the day stays: a teacher's mark is never replaced.
 */
final class Gate
{
    public function __construct(
        private readonly ActivityLog $activity,
        private readonly AttendanceBook $book,
        private readonly CurrentSchool $context,
        private readonly SchoolCalendar $calendar,
        private readonly SchoolSettings $settings,
        private readonly Statuses $statuses,
    ) {}

    /**
     * @return array{student: Student, section: Section, status: AttendanceStatus, already: bool}
     */
    public function arrive(Student $student, CarbonImmutable $at, ?int $membershipId): array
    {
        $school = $this->context->get() ?? abort(404);
        $local = $at->setTimezone($school->timezone);
        $date = $local->toDateString();

        if ($this->book->mode() !== 'daily') {
            throw ValidationException::withMessages(['code' => __('Gate scanning works when attendance is taken once a day.')]);
        }

        if ($student->status !== 'active') {
            throw ValidationException::withMessages(['code' => __(':name is not an active student.', ['name' => $student->fullName()])]);
        }

        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();
        $enrollment = $year === null ? null : Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
            ->where('starts_on', '<=', $date)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date))->first();
        $section = $enrollment === null ? null : Section::query()->with('schoolClass')->find($enrollment->section_id);

        if ($year === null || $section === null) {
            throw ValidationException::withMessages(['code' => __(':name is in no class today.', ['name' => $student->fullName()])]);
        }

        if ($year->archived_at !== null || ! $this->calendar->isOpen($date, $section->branch_id)) {
            throw ValidationException::withMessages(['code' => __('The school is closed today.')]);
        }

        $lateAfter = $this->settings->get('attendance.late_after');
        $late = is_string($lateAfter) && $local->format('H:i') > $lateAfter;
        $status = $this->statuses->all()->firstWhere('key', $late ? 'late' : 'present') ?? abort(500);

        return DB::transaction(function () use ($student, $section, $date, $year, $status, $membershipId): array {
            // Made by scans only: version 0 = "not taken yet" until the class teacher saves the list.
            $session = AttendanceSession::query()->where('section_id', $section->id)->where('on_date', $date)->where('slot', 0)->lockForUpdate()->first()
                ?? $this->activity->quietly(fn (): AttendanceSession => AttendanceSession::query()->create([
                    'academic_year_id' => $year->id, 'section_id' => $section->id, 'on_date' => $date, 'slot' => 0, 'taken_by' => $membershipId, 'version' => 0,
                ]));
            $record = AttendanceRecord::query()->where('attendance_session_id', $session->id)->where('student_id', $student->id)->first();

            if ($record !== null) {
                return ['student' => $student, 'section' => $section, 'status' => AttendanceStatus::query()->findOrFail($record->status_id), 'already' => true];
            }

            // A gate scan does not change the list's version: the class teacher's marks win.
            $record = AttendanceRecord::query()->create([
                'attendance_session_id' => $session->id, 'student_id' => $student->id, 'status_id' => $status->id, 'on_date' => $date,
            ]);

            if ($status->counts_as === 'late') {
                AttendanceAlert::query()->create(['attendance_record_id' => $record->id, 'student_id' => $student->id, 'kind' => 'late', 'on_date' => $date]);
            }

            return ['student' => $student, 'section' => $section, 'status' => $status, 'already' => false];
        });
    }
}
