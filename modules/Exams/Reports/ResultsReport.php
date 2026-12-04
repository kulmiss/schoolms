<?php

declare(strict_types=1);

namespace Modules\Exams\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use Modules\Exams\Dashboard\ExamBoard;

/** The latest published exam of this school year: average mark per class section and subject (as the dashboard). */
final class ResultsReport implements ReportDefinition
{
    public function __construct(private readonly ExamBoard $board) {}

    public function key(): string
    {
        return 'exams.results';
    }

    public function feature(): string
    {
        return 'exams';
    }

    public function permission(): string
    {
        return 'exams.manage';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return (string) __('Exam results');
    }

    public function description(): string
    {
        return (string) __('Average mark per class and subject in the latest published exam.');
    }

    public function filters(): array
    {
        return [];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $exam = $this->board->latest();
        $cells = $exam === null ? [] : $this->board->cells($exam);
        $sections = $this->board->sections(array_values(array_unique(array_column($cells, 'section'))));
        $subjects = $this->board->subjects(array_values(array_unique(array_column($cells, 'subject'))));
        $rows = [];

        foreach ($cells as $cell) {
            $section = $sections[$cell['section']] ?? null;
            $rows[] = ['sort' => [$section?->schoolClass->sort ?? 0, $section?->schoolClass->name ?? '', $section->name ?? '', $subjects[$cell['subject']] ?? ''],
                'cells' => [$section?->label() ?? '—', $subjects[$cell['subject']] ?? '—', $cell['marks'], ExamBoard::average([$cell])]];
        }

        usort($rows, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return new ReportTable(
            $this->title(),
            $exam?->name,
            [new ReportColumn((string) __('Class')), new ReportColumn((string) __('Subject')), new ReportColumn((string) __('Marks'), 'number'),
                new ReportColumn((string) __('Average'), 'percent')],
            array_column($rows, 'cells'),
            $cells === [] ? null : [(string) __('Total'), null, array_sum(array_column($cells, 'marks')), ExamBoard::average($cells)],
        );
    }
}
