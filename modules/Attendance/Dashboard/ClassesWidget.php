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
        // Leaders: one bar per class, from the per-class totals. Teachers: one per own section.
        $groups = [];

        foreach ($sections as $id => $section) {
            $groups[$whole ? (string) $section->schoolClass?->name : $section->label()][] = $whole ? 'class:'.$section->class_id : 'section:'.$id;
        }

        $groups = array_map(fn (array $dims): array => array_values(array_unique($dims)), $groups);
        $totals = $this->board->totals($whole ? ['class:*'] : array_merge(...array_values($groups)), $from, $to);
        $values = [];

        foreach ($groups as $dims) {
            $counts = [];

            foreach ($totals as $perDim) {
                foreach ($dims as $dim) {
                    if (isset($perDim[$dim])) {
                        $counts[] = $perDim[$dim];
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
