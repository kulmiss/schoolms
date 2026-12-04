<?php

declare(strict_types=1);

namespace Modules\Exams\Dashboard;

use App\Dashboard\DashboardWidget;
use App\Models\User;
use Modules\Academic\Models\Section;

/**
 * The latest published exam: leaders see the average per class; teachers the average of each class and
 * subject they teach ("Grade 1 A · Mathematics").
 */
final class ResultsWidget implements DashboardWidget
{
    public function __construct(private readonly ExamBoard $board) {}

    public function order(): int
    {
        return 70;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->board->sees($viewer) || ($exam = $this->board->latest()) === null) {
            return null;
        }

        $cells = $this->board->cells($exam);
        $leader = $this->board->leader($viewer);

        if (! $leader) {
            $me = $this->board->membershipId($viewer);
            $cells = array_values(array_filter($cells, fn (array $c): bool => $me !== null && in_array($me, $c['teachers'], true)));
        }

        if ($cells === []) {
            return null;
        }

        $sections = $this->board->sections(array_values(array_unique(array_column($cells, 'section'))));
        $subjects = $leader ? [] : $this->board->subjects(array_values(array_unique(array_column($cells, 'subject'))));
        $groups = [];

        // In school order: class, then section, then subject.
        usort($cells, function (array $a, array $b) use ($sections, $subjects): int {
            $key = fn (array $c): array => [
                $sections[$c['section']]->schoolClass->sort ?? 0,
                $sections[$c['section']]->schoolClass->name ?? '',
                $sections[$c['section']]->name ?? '',
                $subjects[$c['subject']] ?? '',
            ];

            return $key($a) <=> $key($b);
        });

        foreach ($cells as $cell) {
            $section = $sections[$cell['section']] ?? null;
            $name = $leader
                ? (string) $section?->schoolClass?->name
                : ($section instanceof Section ? $section->label() : '').' · '.($subjects[$cell['subject']] ?? '');
            $groups[$name][] = $cell;
        }

        return [
            'kind' => 'bar',
            'title' => $leader ? 'exams.dash.byClass' : 'exams.dash.mine',
            'subtitle' => $exam->name,
            'unit' => 'percent',
            'label_type' => 'text',
            'labels' => array_map(strval(...), array_keys($groups)),
            'series' => [['key' => 'average', 'label' => 'exams.dash.average', 'values' => array_values(array_map(ExamBoard::average(...), $groups))]],
            'link' => '/exams',
        ];
    }
}
