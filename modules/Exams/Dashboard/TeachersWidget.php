<?php

declare(strict_types=1);

namespace Modules\Exams\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;

/** Leaders: the latest published exam's average per teacher, over the classes and subjects each one teaches. */
final class TeachersWidget implements DashboardWidget
{
    public function __construct(private readonly ExamBoard $board) {}

    public function order(): int
    {
        return 90;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->board->leader($viewer) || ($exam = $this->board->latest()) === null || ($cells = $this->board->cells($exam)) === []) {
            return null;
        }

        $byTeacher = [];

        foreach ($cells as $cell) {
            foreach ($cell['teachers'] as $teacher) {
                $byTeacher[$teacher][] = $cell;
            }
        }

        if ($byTeacher === []) {
            return null;
        }

        $names = $this->board->teacherNames(array_keys($byTeacher));
        $groups = [];

        foreach ($byTeacher as $teacher => $list) {
            // Two staff with the same name stay apart.
            $groups[] = ['name' => $names[$teacher] ?? '—', 'id' => $teacher, 'average' => ExamBoard::average($list)];
        }

        usort($groups, fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['id']] <=> [mb_strtolower($b['name']), $b['id']]);

        return [
            'kind' => 'bar',
            'title' => 'exams.dash.byTeacher',
            'subtitle' => $exam->name,
            'unit' => 'percent',
            'label_type' => 'text',
            'labels' => array_column($groups, 'name'),
            'series' => [['key' => 'average', 'label' => 'exams.dash.average', 'values' => array_column($groups, 'average')]],
            'link' => '/exams',
        ];
    }
}
