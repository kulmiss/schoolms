<?php

declare(strict_types=1);

namespace Modules\Attendance\Dashboard;

use App\Dashboard\InsightSource;
use App\Models\StatFreshDay;
use App\Models\User;
use App\Stats\Stats;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Stats\AttendanceStats;

/**
 * "6 students came on less than 80% of days": over the last 30 days (never before this school year), with at least
 * 5 counted days. A day counts with its most serious mark, as in the reports; excused days are left out; late counts
 * as there. Leaders: the whole school; teachers: their classes.
 *
 * Speed: the past days are counted per student once and kept in the cache under the day totals' "fresh" marks
 * (any change to a past day renews them, so a new key is used); today is counted live.
 */
final class LowAttendanceInsights implements InsightSource
{
    /** Below this share of counted days. */
    public const PERCENT = 80;

    /** Counted days needed before a student is judged. */
    public const MIN_DAYS = 5;

    public function __construct(
        private readonly AttendanceBoard $board,
        private readonly Stats $stats,
        private readonly CurrentSchool $context,
        private readonly Cache $cache,
    ) {}

    public function insights(User $viewer): array
    {
        $sections = $this->board->sections($viewer);

        if ($sections === null) {
            return [];
        }

        $whole = $this->board->wholeSchool($viewer);
        $only = $whole ? null : array_keys($sections);
        [$from, $today] = $this->board->window();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        $days = $from <= $yesterday ? $this->past($only, $from, $yesterday) : [];

        foreach ($this->perStudent($only, $today, $today) as $student => [$there, $away]) {
            $days[$student] = [($days[$student][0] ?? 0) + $there, ($days[$student][1] ?? 0) + $away];
        }

        $low = 0;

        foreach ($days as [$there, $away]) {
            // there / counted < 80%  ⇔  100·there < 80·counted (whole numbers, no rounding).
            if ($there + $away >= self::MIN_DAYS && 100 * $there < self::PERCENT * ($there + $away)) {
                $low++;
            }
        }

        return $low === 0 ? [] : [['label' => $whole ? 'attendance.insight.lowSchool' : 'attendance.insight.lowMine',
            'params' => ['count' => $low, 'percent' => self::PERCENT], 'tone' => 'bad', 'link' => '/attendance']];
    }

    /**
     * Past days per student, kept until any of those days changes.
     *
     * @param  list<int>|null  $sections  null: whole school
     * @return array<int, array{0: int, 1: int}>
     */
    private function past(?array $sections, string $from, string $to): array
    {
        // Makes sure every past day has its fresh mark; a change to a day renews it.
        $this->stats->daily(AttendanceStats::KEY, $from, $to, ['']);
        $marks = StatFreshDay::query()->where('source', AttendanceStats::KEY)->whereBetween('on_date', [$from, $to]);
        $version = $marks->count().'.'.(int) $marks->max('id');
        $scope = $sections === null ? 'all' : md5(implode(',', $sections));
        $key = implode(':', ['insights.attendance.low', $this->context->id(), $scope, $from, $to, $version]);

        /** @var array<int, array{0: int, 1: int}> */
        return $this->cache->remember($key, now()->addDay(), fn (): array => $this->perStudent($sections, $from, $to));
    }

    /**
     * Days there (present or late) and away (absent) per student; excused days are left out.
     *
     * @param  list<int>|null  $sections
     * @return array<int, array{0: int, 1: int}>
     */
    private function perStudent(?array $sections, string $from, string $to): array
    {
        $rows = AttendanceRecord::query()
            ->join('attendance_sessions as se', 'se.id', '=', 'attendance_records.attendance_session_id')
            ->join('attendance_statuses as st', 'st.id', '=', 'attendance_records.status_id')
            ->where('se.version', '>', 0)
            ->whereBetween('attendance_records.on_date', [$from, $to])
            ->when($sections !== null, fn ($q) => $q->whereIn('se.section_id', $sections ?? []))
            ->groupBy('attendance_records.on_date', 'attendance_records.student_id')
            ->selectRaw("attendance_records.student_id as student, MAX(CASE st.counts_as WHEN 'absent' THEN 3 WHEN 'late' THEN 2 WHEN 'excused' THEN 1 ELSE 0 END) as sev")
            ->toBase()->get();
        $days = [];

        foreach ($rows as $row) {
            $sev = (int) $row->sev;
            $student = (int) $row->student;
            $days[$student] ??= [0, 0];
            $days[$student][0] += $sev === 0 || $sev === 2 ? 1 : 0;
            $days[$student][1] += $sev === 3 ? 1 : 0;
        }

        return $days;
    }
}
