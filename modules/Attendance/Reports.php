<?php

declare(strict_types=1);

namespace Modules\Attendance;

use Illuminate\Support\Collection;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Attendance in numbers. One day counts once per student: with several lessons a day,
 * the day shows the most serious mark (absent, then late, then excused, then present).
 * Rate = (present + late) / (present + late + absent): excused days are not held against anyone.
 */
final class Reports
{
    private const SEVERITY = ['present' => 0, 'excused' => 1, 'late' => 2, 'absent' => 3];

    public function __construct(private readonly SchoolCalendar $calendar) {}

    /**
     * Each marked day of one student in a range: the most serious mark of that day.
     *
     * @return Collection<string, array{date: string, kind: string, name: string, code: string, color: string, note: string|null}> date => day
     */
    public function studentDays(Student $student, string $from, string $to, ?int $sectionId = null): Collection
    {
        $rows = AttendanceRecord::query()
            ->join('attendance_statuses as st', 'st.id', '=', 'attendance_records.status_id')
            ->join('attendance_sessions as se', 'se.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_records.student_id', $student->id)
            ->whereBetween('attendance_records.on_date', [$from, $to])
            ->where('se.version', '>', 0)
            ->when($sectionId !== null, fn ($q) => $q->where('se.section_id', $sectionId))
            ->orderBy('attendance_records.on_date')
            ->get(['attendance_records.on_date', 'attendance_records.note', 'st.counts_as', 'st.name', 'st.code', 'st.color']);

        return self::worstPerDay($rows);
    }

    /**
     * @param  Collection<string, array{date: string, kind: string, name: string, code: string, color: string, note: string|null}>  $days
     * @return array{present: int, absent: int, late: int, excused: int, days: int, rate: float|null}
     */
    public static function totals(Collection $days): array
    {
        $count = fn (string $kind): int => $days->where('kind', $kind)->count();
        [$present, $absent, $late, $excused] = [$count('present'), $count('absent'), $count('late'), $count('excused')];
        $counted = $present + $late + $absent;

        return [
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'excused' => $excused,
            'days' => $days->count(),
            'rate' => $counted === 0 ? null : round(($present + $late) * 100 / $counted, 1),
        ];
    }

    /**
     * A student's year: totals, per term, and the days that were not "present".
     *
     * @return array<string, mixed>
     */
    public function studentYear(Student $student, AcademicYear $year): array
    {
        $to = min($year->ends_on->toDateString(), $this->calendar->today());
        $days = $this->studentDays($student, $year->starts_on->toDateString(), $to);

        return [
            'year' => ['id' => $year->ulid, 'name' => $year->name],
            'totals' => self::totals($days),
            'terms' => Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->get()
                ->map(fn (Term $term): array => [
                    'name' => $term->name,
                    'totals' => self::totals($days->filter(fn (array $d): bool => $d['date'] >= $term->starts_on->toDateString() && $d['date'] <= $term->ends_on->toDateString())),
                ])->all(),
            'days' => $days->reject(fn (array $d): bool => $d['kind'] === 'present')->sortByDesc('date')->values()->all(),
        ];
    }

    /**
     * A class in a range (a month): students × open days.
     * A cell is the day's mark, null (not taken), or "out" (not in this class that day).
     *
     * @return array{days: list<string>, students: list<array{id: string, name: string, number: string|null, cells: array<string, array{kind: string, code: string, color: string}|null|string>, totals: array<string, int|float|null>}>, day_totals: array<string, array<string, int>>}
     */
    public function month(Section $section, string $from, string $to): array
    {
        $days = $this->calendar->openDaysBetween($from, min($to, $this->calendar->today()), $section->branch_id);
        $enrollments = Enrollment::query()->where('section_id', $section->id)->where('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))->get()->groupBy('student_id');
        $students = Student::query()->withTrashed()->whereIn('id', $enrollments->keys())->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        $sessions = AttendanceSession::query()->where('section_id', $section->id)->whereBetween('on_date', [$from, $to])->where('version', '>', 0)->pluck('id');
        $records = AttendanceRecord::query()
            ->join('attendance_statuses as st', 'st.id', '=', 'attendance_records.status_id')
            ->whereIn('attendance_records.attendance_session_id', $sessions)
            ->get(['attendance_records.student_id', 'attendance_records.on_date', 'attendance_records.note', 'st.counts_as', 'st.name', 'st.code', 'st.color'])
            ->groupBy('student_id');

        $dayTotals = array_fill_keys($days, array_fill_keys(array_keys(self::SEVERITY), 0));
        $rows = [];

        foreach ($students as $student) {
            $marks = self::worstPerDay($records->get($student->id, collect()));
            $periods = $enrollments->get($student->id, collect());
            $cells = [];

            foreach ($days as $day) {
                $inClass = $periods->contains(fn (Enrollment $e): bool => $e->starts_on->toDateString() <= $day && ($e->ends_on === null || $e->ends_on->toDateString() >= $day));
                $mark = $marks->get($day);
                $cells[$day] = ! $inClass ? 'out' : ($mark === null ? null : ['kind' => $mark['kind'], 'code' => $mark['code'], 'color' => $mark['color']]);

                if ($inClass && $mark !== null) {
                    $dayTotals[$day][$mark['kind']]++;
                }
            }

            $rows[] = [
                'id' => $student->ulid,
                'name' => $student->fullName(),
                'number' => $student->student_no,
                'cells' => $cells,
                'totals' => self::totals($marks->only($days)),
            ];
        }

        return ['days' => $days, 'students' => $rows, 'day_totals' => $dayTotals];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $rows  with counts_as, name, code, color, on_date, note
     * @return Collection<string, array{date: string, kind: string, name: string, code: string, color: string, note: string|null}>
     */
    private static function worstPerDay(Collection $rows): Collection
    {
        $days = [];

        foreach ($rows as $row) {
            $date = $row->on_date->toDateString();
            $kind = (string) $row->getAttribute('counts_as');
            $current = $days[$date] ?? null;

            if ($current === null || self::SEVERITY[$kind] > self::SEVERITY[$current['kind']]) {
                $days[$date] = [
                    'date' => $date,
                    'kind' => $kind,
                    'name' => (string) $row->getAttribute('name'),
                    'code' => (string) $row->getAttribute('code'),
                    'color' => (string) $row->getAttribute('color'),
                    'note' => $row->note,
                ];
            }
        }

        return collect($days);
    }
}
