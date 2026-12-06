<?php

declare(strict_types=1);

namespace Modules\Attendance\Stats;

use App\Stats\Stats;
use App\Stats\StatSource;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\Section;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Models\AttendanceStatus;

/**
 * Attendance per section, per class and for the whole school (dim ""), per day, for dashboards: how many
 * students were present, late, absent or excused.
 * Like the attendance reports, a student counts once a day with the most serious mark of that day in that class
 * (absent, then late, then excused, then present), and only lists a teacher saved count (not gate scans alone).
 */
final class AttendanceStats implements StatSource
{
    public const KEY = 'attendance';

    /** Most serious last, as in Reports. */
    public const KINDS = [0 => 'present', 1 => 'excused', 2 => 'late', 3 => 'absent'];

    public function key(): string
    {
        return self::KEY;
    }

    public function feature(): string
    {
        return 'attendance';
    }

    public function compute(string $from, string $to): iterable
    {
        $perStudent = AttendanceRecord::query()
            ->join('attendance_sessions as se', 'se.id', '=', 'attendance_records.attendance_session_id')
            ->join('attendance_statuses as st', 'st.id', '=', 'attendance_records.status_id')
            ->where('se.version', '>', 0)
            ->whereBetween('attendance_records.on_date', [$from, $to])
            ->groupBy('attendance_records.on_date', 'se.section_id', 'attendance_records.student_id')
            ->selectRaw("attendance_records.on_date as d, se.section_id as s, MAX(CASE st.counts_as WHEN 'absent' THEN 3 WHEN 'late' THEN 2 WHEN 'excused' THEN 1 ELSE 0 END) as sev")
            ->toBase();

        $rows = DB::query()->fromSub($perStudent, 'x')->groupBy('d', 's', 'sev')->orderBy('d')->orderBy('s')->orderBy('sev')
            ->selectRaw('d, s, sev, COUNT(*) as n')->get();

        $classOf = Section::query()->whereIn('id', $rows->pluck('s')->map(intval(...))->unique()->all())->pluck('class_id', 'id');
        // Also per class and for the whole school (dim ""), so dashboards read a few rows, not one per section.
        $sums = [];

        foreach ($rows as $row) {
            $day = substr((string) $row->d, 0, 10);
            $kind = self::KINDS[(int) $row->sev];
            $n = (int) $row->n;

            yield ['on_date' => $day, 'dim' => 'section:'.(int) $row->s, 'metric' => $kind, 'value' => $n];

            $class = $classOf->get((int) $row->s);

            foreach ($class === null ? [''] : ['class:'.(int) $class, ''] as $dim) {
                $sums[$day][$dim][$kind] = ($sums[$day][$dim][$kind] ?? 0) + $n;
            }
        }

        foreach ($sums as $day => $dims) {
            foreach ($dims as $dim => $kinds) {
                foreach ($kinds as $kind => $n) {
                    yield ['on_date' => (string) $day, 'dim' => (string) $dim, 'metric' => $kind, 'value' => $n];
                }
            }
        }
    }

    public function watches(): array
    {
        $days = fn (Model $m): array => [self::date($m->getOriginal('on_date')), self::date($m->getAttribute('on_date'))];

        // A custom mark that now counts as something else changes every day it was used.
        $meaning = fn (Model $m): array => $m->wasChanged('counts_as') ? [Stats::ALL_DAYS] : [];

        return [AttendanceRecord::class => $days, AttendanceSession::class => $days, AttendanceStatus::class => $meaning];
    }

    private static function date(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : substr((string) $value, 0, 10));
    }
}
