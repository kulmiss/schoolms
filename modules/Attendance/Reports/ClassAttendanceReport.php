<?php

declare(strict_types=1);

namespace Modules\Attendance\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use App\Schools\SchoolDates;
use App\Stats\Stats;
use App\Tenancy\CurrentSchool;
use Modules\Academic\Models\Section;
use Modules\Attendance\Dashboard\AttendanceBoard;
use Modules\Attendance\Stats\AttendanceStats;

/**
 * Attendance per class section over a date range: student-days present, late, absent, excused, and the rate
 * (present + late of all counted, excused left out), as in the attendance reports and the dashboard.
 */
final class ClassAttendanceReport implements ReportDefinition
{
    public function __construct(private readonly Stats $stats, private readonly CurrentSchool $context) {}

    public function key(): string
    {
        return 'attendance.classes';
    }

    public function feature(): string
    {
        return 'attendance';
    }

    public function permission(): string
    {
        return 'attendance.manage';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return (string) __('Attendance by class');
    }

    public function description(): string
    {
        return (string) __('Days present, late, absent and excused per class, and the attendance rate.');
    }

    public function filters(): array
    {
        return ['range'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $from = (string) $filters->from;
        $to = (string) $filters->to;
        $kinds = ['present', 'late', 'absent', 'excused'];
        $sums = [];

        foreach ($this->stats->daily(AttendanceStats::KEY, $from, $to, ['section:*']) as $row) {
            $id = (int) substr($row['dim'], strlen('section:'));
            $sums[$id][$row['metric']] = ($sums[$id][$row['metric']] ?? 0) + $row['value'];
        }

        $sections = Section::query()->with('schoolClass')->whereIn('id', array_keys($sums))->get()
            ->sortBy(fn (Section $s): array => [$s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name]);
        $rows = [];
        $all = [];

        foreach ($sections as $section) {
            $counts = $sums[$section->id];
            $rows[] = [$section->label(), ...array_map(fn (string $k): int => $counts[$k] ?? 0, $kinds), AttendanceBoard::rate([$counts])];
            $all[] = $counts;
        }

        $school = $this->context->get() ?? abort(404);
        $total = fn (string $k): int => array_sum(array_column($all, $k));

        return new ReportTable(
            $this->title(),
            SchoolDates::day($school, $from).' – '.SchoolDates::day($school, $to),
            [new ReportColumn((string) __('Class')), new ReportColumn((string) __('Present'), 'number'), new ReportColumn((string) __('Late'), 'number'),
                new ReportColumn((string) __('Absent'), 'number'), new ReportColumn((string) __('Excused'), 'number'), new ReportColumn((string) __('Rate'), 'percent')],
            $rows,
            $rows === [] ? null : [(string) __('Total'), ...array_map($total, $kinds), AttendanceBoard::rate($all)],
        );
    }
}
