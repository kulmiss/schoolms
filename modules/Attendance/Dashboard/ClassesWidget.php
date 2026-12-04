<?php

declare(strict_types=1);

namespace Modules\Attendance\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;

/** Present rate of the last 30 days per class (leaders: per class of the school; teachers: per own section). */
final class ClassesWidget implements DashboardWidget
{
    public function __construct(private readonly AttendanceBoard $board) {}

    public function order(): int
    {
        return 30;
    }

    public function widget(User $viewer): ?array
    {
        $sections = $this->board->sections($viewer);

        if ($sections === null) {
            return null;
        }

        $whole = $this->board->wholeSchool($viewer);
        [$from, $to] = $this->board->window();
        $groups = [];

        foreach ($sections as $id => $section) {
            $name = $whole ? (string) $section->schoolClass?->name : $section->label();
            $groups[$name] ??= [];
            $groups[$name][] = $id;
        }

        $totals = $this->board->totals($sections, $from, $to);
        $values = [];

        foreach ($groups as $ids) {
            $counts = [];

            foreach ($totals as $perSection) {
                foreach ($ids as $id) {
                    if (isset($perSection[$id])) {
                        $counts[] = $perSection[$id];
                    }
                }
            }

            $values[] = AttendanceBoard::rate($counts);
        }

        return [
            'kind' => 'bar',
            'title' => $whole ? 'attendance.dash.byClass' : 'attendance.dash.bySection',
            'unit' => 'percent',
            'label_type' => 'text',
            'labels' => array_map(strval(...), array_keys($groups)),
            'series' => [['key' => 'rate', 'label' => 'attendance.dash.rate', 'values' => $values]],
            'link' => '/attendance',
        ];
    }
}
