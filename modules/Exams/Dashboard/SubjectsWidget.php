<?php

declare(strict_types=1);

namespace Modules\Exams\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;

/** Leaders: the latest published exam's average per subject, over all classes, by subject name. */
final class SubjectsWidget implements DashboardWidget
{
    public function __construct(private readonly ExamBoard $board) {}

    public function order(): int
    {
        return 80;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->board->leader($viewer) || ($exam = $this->board->latest()) === null || ($cells = $this->board->cells($exam)) === []) {
            return null;
        }

        $names = $this->board->subjects(array_values(array_unique(array_column($cells, 'subject'))));
        $groups = [];

        foreach ($cells as $cell) {
            $groups[$names[$cell['subject']] ?? '—'][] = $cell;
        }

        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'kind' => 'bar',
            'title' => 'exams.dash.bySubject',
            'subtitle' => $exam->name,
            'unit' => 'percent',
            'label_type' => 'text',
            'labels' => array_map(strval(...), array_keys($groups)),
            'series' => [['key' => 'average', 'label' => 'exams.dash.average', 'values' => array_values(array_map(ExamBoard::average(...), $groups))]],
            'link' => '/exams',
        ];
    }
}
