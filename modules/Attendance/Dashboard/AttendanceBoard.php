<?php

declare(strict_types=1);

namespace Modules\Attendance\Dashboard;

use App\Access\Access;
use App\Models\User;
use App\Stats\Stats;
use Carbon\CarbonImmutable;
use Modules\Academic\Models\Section;
use Modules\Academic\Teaching;
use Modules\Attendance\Stats\AttendanceStats;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;

/**
 * What the attendance boxes of the dashboard share: whose classes the viewer sees and the day totals.
 * Leaders (attendance.manage in all branches) see the whole school; others with attendance.take see the
 * classes they teach. Rate = (present + late) / (present + late + absent), as in the reports.
 */
final class AttendanceBoard
{
    /** Days the trend and the class bars look back, today included. */
    public const DAYS = 30;

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly SchoolCalendar $calendar,
        private readonly Stats $stats,
    ) {}

    /**
     * The sections the viewer sees, with students this school year: id => section. Null: the viewer sees none.
     *
     * @return array<int, Section>|null
     */
    public function sections(User $viewer): ?array
    {
        $all = $this->access->can($viewer, 'attendance.manage');

        if (! $all && ! $this->access->can($viewer, 'attendance.take')) {
            return null;
        }

        $year = Enrollments::currentYear();

        if ($year === null) {
            return null;
        }

        $mine = $all ? null : $this->teaching->sectionsOf($this->access->membership($viewer)?->id);

        if ($mine === []) {
            return null;
        }

        $today = $this->calendar->today();
        $withStudents = Enrollment::query()->where('academic_year_id', $year->id)->where('starts_on', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->when($mine !== null, fn ($q) => $q->whereIn('section_id', $mine))
            ->distinct()->pluck('section_id')->map(intval(...))->all();

        if ($withStudents === []) {
            return null;
        }

        return Section::query()->with('schoolClass')->whereIn('id', $withStudents)->get()
            ->sortBy(fn (Section $s): array => [$s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name])
            ->keyBy('id')->all();
    }

    /** Is the viewer a leader who sees the whole school? */
    public function wholeSchool(User $viewer): bool
    {
        return $this->access->can($viewer, 'attendance.manage');
    }

    /**
     * Day totals: day => split => kind => students. Splits: "" (whole school), "class:7", "section:12".
     *
     * @param  list<string>  $dims  see Stats::daily()
     * @return array<string, array<string, array<string, int>>>
     */
    public function totals(array $dims, string $from, string $to): array
    {
        $days = [];

        foreach ($this->stats->daily(AttendanceStats::KEY, $from, $to, $dims) as $row) {
            $days[$row['on_date']][$row['dim']][$row['metric']] = $row['value'];
        }

        return $days;
    }

    /**
     * The splits a viewer reads: the whole school for leaders, their sections for teachers.
     *
     * @param  array<int, Section>  $sections
     * @return list<string>
     */
    public function dimsFor(User $viewer, array $sections, string $wholeSchool): array
    {
        return $this->wholeSchool($viewer) ? [$wholeSchool] : array_map(fn (int $id): string => 'section:'.$id, array_keys($sections));
    }

    /**
     * @param  list<array<string, int>>  $counts
     */
    public static function rate(array $counts): ?float
    {
        $present = $late = $absent = 0;

        foreach ($counts as $kinds) {
            $present += $kinds['present'] ?? 0;
            $late += $kinds['late'] ?? 0;
            $absent += $kinds['absent'] ?? 0;
        }

        $counted = $present + $late + $absent;

        // One decimal, half up, in whole numbers (no float rounding surprises).
        return $counted === 0 ? null : intdiv(($present + $late) * 2000 + $counted, 2 * $counted) / 10;
    }

    /** @return array{0: string, 1: string} first and last day of the look-back, never before this school year */
    public function window(): array
    {
        $today = $this->calendar->today();
        $from = CarbonImmutable::parse($today)->subDays(self::DAYS - 1)->toDateString();
        $yearStart = Enrollments::currentYear()?->starts_on?->toDateString();

        return [$yearStart !== null && $yearStart > $from && $yearStart <= $today ? $yearStart : $from, $today];
    }

    public function today(): string
    {
        return $this->calendar->today();
    }

    /**
     * @return list<string>
     */
    public function openDays(string $from, string $to): array
    {
        return $this->calendar->openDaysBetween($from, $to);
    }

    public function isOpen(string $day): bool
    {
        return $this->calendar->isOpen($day);
    }
}
