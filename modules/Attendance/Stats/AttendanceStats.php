<?php

declare(strict_types=1);

namespace Modules\Attendance\Stats;

use App\Stats\StatSource;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;

/**
 * Attendance per class (section) and day, for dashboards: how many students were present, late, absent or excused.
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

        foreach ($rows as $row) {
            yield ['on_date' => substr((string) $row->d, 0, 10), 'dim' => 'section:'.(int) $row->s, 'metric' => self::KINDS[(int) $row->sev], 'value' => (int) $row->n];
        }
    }

    public function watches(): array
    {
        $days = fn (Model $m): array => [self::date($m->getOriginal('on_date')), self::date($m->getAttribute('on_date'))];

        return [AttendanceRecord::class => $days, AttendanceSession::class => $days];
    }

    private static function date(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : substr((string) $value, 0, 10));
    }
}
