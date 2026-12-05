<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Attendance\Statuses;
use Modules\Calendar\Models\Holiday;
use Modules\Calendar\SchoolCalendar;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Models\Enrollment;
use Modules\Timetable\Models\TimetableEntry;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A year of attendance for a demo school: all of last year and this year up to yesterday
 * (today is left for people to try). Written in bulk: hundreds of thousands of rows.
 * Its own random seed, so the rest of the demo stays the same.
 */
final class DemoAttendance
{
    private const CHUNK = 500;

    private Randomizer $random;

    /** @var array<int, array{absent: float, late: float, excused: float}> student id => how often */
    private array $habits = [];

    /** @var array<string, int> status key => id */
    private array $status = [];

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly SchoolCalendar $calendar,
        private readonly SchoolSettings $settings,
        private readonly Statuses $statuses,
    ) {}

    /**
     * @return array{sessions: int, records: int, staff_days: int}
     */
    public function fill(DemoProfile $profile, AcademicYear $previous, AcademicYear $current): array
    {
        $this->random = new Randomizer(new Mt19937($profile->seed + 7));
        $this->habits = [];

        foreach ($profile->holidays as [$name, $from, $to]) {
            Holiday::query()->create(['name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
        }

        $this->statuses->all();
        AttendanceStatus::query()->create(['name' => 'Sick', 'code' => 'S', 'color' => 'purple', 'counts_as' => 'excused', 'sort' => 50]);
        $this->status = AttendanceStatus::query()->get()->mapWithKeys(fn (AttendanceStatus $s): array => [$s->key ?? 'sick' => $s->id])->all();

        $yesterday = CarbonImmutable::parse($this->calendar->today())->subDay()->toDateString();
        $counts = ['sessions' => 0, 'records' => 0, 'staff_days' => 0];

        foreach ([[$previous, $previous->ends_on->toDateString(), false], [$current, min($current->ends_on->toDateString(), $yesterday), $profile->perLessonThisYear]] as [$year, $until, $perLesson]) {
            if ($until < $year->starts_on->toDateString()) {
                continue;
            }

            [$sessions, $records] = $this->year($year, $year->starts_on->toDateString(), $until, $perLesson);
            $counts['sessions'] += $sessions;
            $counts['records'] += $records;
        }

        if ($profile->perLessonThisYear) {
            $this->settings->update(['attendance.mode' => 'period']);
        }

        $this->alerts($yesterday);
        $counts['staff_days'] = $this->staff($current->starts_on->toDateString(), min($current->ends_on->toDateString(), $yesterday));

        return $counts;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function year(AcademicYear $year, string $from, string $to, bool $perLesson): array
    {
        $school = $this->context->idOrFail();
        $zone = $this->context->get()->timezone ?? 'UTC';
        $sessions = 0;
        $records = 0;
        $rows = [];
        $enrollments = Enrollment::query()->where('academic_year_id', $year->id)->get()->groupBy('section_id');
        $lessons = $perLesson
            ? TimetableEntry::query()->where('academic_year_id', $year->id)->get()->groupBy(fn (TimetableEntry $e): string => $e->section_id.'|'.$e->weekday)
            : collect();
        $openDays = [];

        foreach (Section::query()->orderBy('id')->get() as $section) {
            $days = $openDays[$section->branch_id ?? 0] ??= $this->calendar->openDaysBetween($from, $to, $section->branch_id);
            /** @var Collection<int, Enrollment> $members */
            $members = $enrollments->get($section->id, collect());

            foreach ($days as $day) {
                $present = $members->filter(fn (Enrollment $e): bool => $e->starts_on->toDateString() <= $day && ($e->ends_on === null || $e->ends_on->toDateString() >= $day))
                    ->pluck('student_id')->unique()->values();

                if ($present->isEmpty()) {
                    continue;
                }

                // One mark per student per day; with lessons, the same day mark in each lesson (rarely late to one).
                $marks = $present->mapWithKeys(fn (int $id): array => [$id => $this->mark($id)])->all();
                $slots = $perLesson
                    ? $lessons->get($section->id.'|'.CarbonImmutable::parse($day)->dayOfWeek, collect())->map(fn (TimetableEntry $e): array => [$e->period_id, $e->id, $e->subject_id, $e->teacher_id])->all()
                    : [[0, null, null, $section->class_teacher_id]];

                foreach ($slots as [$slot, $entry, $subject, $taker]) {
                    $at = CarbonImmutable::parse("$day 08:05", $zone)->utc()->format('Y-m-d H:i:s');
                    $sessionId = DB::table('attendance_sessions')->insertGetId([
                        'school_id' => $school, 'ulid' => strtolower((string) Str::ulid()), 'academic_year_id' => $year->id,
                        'section_id' => $section->id, 'on_date' => $day, 'slot' => $slot, 'timetable_entry_id' => $entry,
                        'subject_id' => $subject, 'taken_by' => $taker, 'version' => 1, 'created_at' => $at, 'updated_at' => $at,
                    ]);
                    $sessions++;

                    foreach ($marks as $student => $kind) {
                        if ($slot !== 0 && $kind === 'present' && $this->random->getFloat(0, 1) < 0.01) {
                            $kind = 'late';
                        }

                        $rows[] = [
                            'school_id' => $school, 'attendance_session_id' => $sessionId, 'student_id' => $student,
                            'status_id' => $this->status[$kind], 'on_date' => $day,
                            'note' => $kind === 'sick' && $this->random->getInt(1, 3) === 1 ? 'Parent called' : null,
                            'created_at' => $at, 'updated_at' => $at,
                        ];
                        $records++;

                        if (count($rows) >= self::CHUNK) {
                            DB::table('attendance_records')->insert($rows);
                            $rows = [];
                        }
                    }
                }
            }
        }

        if ($rows !== []) {
            DB::table('attendance_records')->insert($rows);
        }

        return [$sessions, $records];
    }

    /** Most students miss a few days; some miss many (so reports have something to show). */
    private function mark(int $student): string
    {
        $habit = $this->habits[$student] ??= match (true) {
            ($r = $this->random->getFloat(0, 1)) < 0.03 => ['absent' => $this->random->getFloat(0.15, 0.3), 'late' => $this->random->getFloat(0.05, 0.12), 'excused' => 0.02],
            $r < 0.15 => ['absent' => $this->random->getFloat(0.06, 0.12), 'late' => $this->random->getFloat(0.02, 0.06), 'excused' => 0.015],
            default => ['absent' => $this->random->getFloat(0.01, 0.05), 'late' => $this->random->getFloat(0.01, 0.04), 'excused' => 0.01],
        };
        $roll = $this->random->getFloat(0, 1);

        return match (true) {
            $roll < $habit['absent'] => 'absent',
            $roll < $habit['absent'] + $habit['late'] => 'late',
            $roll < $habit['absent'] + $habit['late'] + $habit['excused'] => $this->random->getInt(0, 1) === 0 ? 'excused' : 'sick',
            default => 'present',
        };
    }

    /** The last school day's absent / late marks wait as alerts for Phase 6 (older ones count as sent). */
    private function alerts(string $yesterday): void
    {
        $school = $this->context->idOrFail();
        $last = DB::table('attendance_records')->where('school_id', $school)->where('on_date', '<=', $yesterday)->max('on_date');

        if ($last === null) {
            return;
        }

        $rows = DB::table('attendance_records as r')->join('attendance_statuses as s', 's.id', '=', 'r.status_id')
            ->where('r.school_id', $school)->where('r.on_date', $last)->whereIn('s.counts_as', ['absent', 'late'])
            ->get(['r.id', 'r.student_id', 'r.on_date', 's.counts_as'])
            ->unique('student_id')
            ->map(fn (object $r): array => [
                'school_id' => $school, 'attendance_record_id' => $r->id, 'student_id' => $r->student_id,
                'kind' => $r->counts_as, 'on_date' => $r->on_date, 'sent_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ])->values()->all();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('attendance_alerts')->insert($chunk);
        }
    }

    /** Staff check-ins this year: most days, in around 7, out after 15:30. */
    private function staff(string $from, string $to): int
    {
        if ($to < $from) {
            return 0;
        }

        $school = $this->context->idOrFail();
        $zone = $this->context->get()->timezone ?? 'UTC';
        $members = StaffProfile::query()->orderBy('membership_id')->pluck('membership_id');
        $rows = [];
        $count = 0;

        foreach ($this->calendar->openDaysBetween($from, $to) as $day) {
            foreach ($members as $member) {
                if ($this->random->getFloat(0, 1) < 0.03) {
                    continue;
                }

                $in = CarbonImmutable::parse("$day 06:50", $zone)->addMinutes($this->random->getInt(0, 60));
                $out = CarbonImmutable::parse("$day 15:30", $zone)->addMinutes($this->random->getInt(0, 120));
                $rows[] = [
                    'school_id' => $school, 'membership_id' => $member, 'on_date' => $day,
                    'checked_in_at' => $in->utc()->format('Y-m-d H:i:s'), 'checked_out_at' => $out->utc()->format('Y-m-d H:i:s'),
                    'method' => $this->random->getInt(1, 10) <= 6 ? 'gate' : 'self',
                    'created_at' => now(), 'updated_at' => now(),
                ];
                $count++;
            }
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('staff_attendance')->insert($chunk);
        }

        return $count;
    }
}
