<?php

declare(strict_types=1);

namespace Modules\Attendance\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;

/** Present rate per school day over the last 30 days (whole school for leaders, own classes for teachers). */
final class TrendWidget implements DashboardWidget
{
    public function __construct(private readonly AttendanceBoard $board) {}

    public function order(): int
    {
        return 20;
    }

    public function widget(User $viewer): ?array
    {
        $sections = $this->board->sections($viewer);

        if ($sections === null) {
            return null;
        }

        [$from, $to] = $this->board->window();
        // Leaders read the whole-school totals (a few rows a day); teachers their sections.
        $totals = $this->board->totals($this->board->dimsFor($viewer, $sections, ''), $from, $to);
        // School days, and any other day someone took attendance on.
        $days = array_values(array_unique([...$this->board->openDays($from, $to), ...array_keys($totals)]));
        sort($days);

        return [
            'kind' => 'line',
            'title' => $this->board->wholeSchool($viewer) ? 'attendance.dash.trendSchool' : 'attendance.dash.trendMine',
            'unit' => 'percent',
            'label_type' => 'day',
            'labels' => $days,
            'series' => [['key' => 'rate', 'label' => 'attendance.dash.rate',
                'values' => array_map(fn (string $day): ?float => AttendanceBoard::rate(array_values($totals[$day] ?? [])), $days)]],
            'link' => '/attendance',
        ];
    }
}
