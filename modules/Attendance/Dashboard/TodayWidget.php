<?php

declare(strict_types=1);

namespace Modules\Attendance\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;

/** Today: how many of the viewer's classes took attendance, and the present rate, absences and late arrivals. */
final class TodayWidget implements DashboardWidget
{
    public function __construct(private readonly AttendanceBoard $board) {}

    public function order(): int
    {
        return 10;
    }

    public function widget(User $viewer): ?array
    {
        $sections = $this->board->sections($viewer);

        if ($sections === null) {
            return null;
        }

        $today = $this->board->today();
        // Per section: which classes took attendance (only those the viewer sees, with students).
        $dims = array_map(fn (int $id): string => 'section:'.$id, array_keys($sections));
        $marked = $this->board->totals($dims, $today, $today)[$today] ?? [];
        $sum = fn (string $kind): int => array_sum(array_map(fn (array $kinds): int => $kinds[$kind] ?? 0, $marked));

        return [
            'kind' => 'stats',
            'title' => 'attendance.dash.today',
            'closed' => ! $this->board->isOpen($today),
            'items' => [
                ['label' => 'attendance.dash.taken', 'value' => count($marked), 'of' => count($sections), 'unit' => 'count', 'link' => '/attendance'],
                ['label' => 'attendance.dash.rate', 'value' => AttendanceBoard::rate(array_values($marked)), 'unit' => 'percent'],
                ['label' => 'attendance.dash.absent', 'value' => $sum('absent'), 'unit' => 'count', 'tone' => $sum('absent') > 0 ? 'bad' : 'good'],
                ['label' => 'attendance.dash.late', 'value' => $sum('late'), 'unit' => 'count', 'tone' => $sum('late') > 0 ? 'warn' : 'good'],
            ],
        ];
    }
}
