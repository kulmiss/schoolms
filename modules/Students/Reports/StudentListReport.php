<?php

declare(strict_types=1);

namespace Modules\Students\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/** Students placed in a class this school year (or in one section): number, name, gender, class, admitted, status. */
final class StudentListReport implements ReportDefinition
{
    public function key(): string
    {
        return 'students.list';
    }

    public function feature(): string
    {
        return 'students';
    }

    public function permission(): string
    {
        return 'students.view_all';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return (string) __('Student list');
    }

    public function description(): string
    {
        return (string) __('Students in each class this school year.');
    }

    public function filters(): array
    {
        return ['section'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $year = Enrollments::currentYear();
        $placements = $year === null ? collect() : Enrollment::query()->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->when($filters->sectionId !== null, fn ($q) => $q->where('section_id', $filters->sectionId))
            ->whereIn('student_id', Student::query()->select('id'))
            ->get(['student_id', 'section_id']);
        $sections = Section::query()->with('schoolClass')->whereIn('id', $placements->pluck('section_id')->unique()->all())->get()->keyBy('id');
        $students = Student::query()->whereIn('id', $placements->pluck('student_id')->unique()->all())->get()->keyBy('id');
        $rows = [];

        foreach ($placements as $p) {
            $student = $students->get($p->student_id);
            $section = $sections->get($p->section_id);

            if ($student !== null && $section !== null) {
                $rows[] = ['sort' => [$section->schoolClass->sort ?? 0, $section->schoolClass->name ?? '', $section->name, $student->last_name, $student->first_name, $student->id],
                    'cells' => [(string) $student->student_no, $student->fullName(), (string) __(ucfirst((string) $student->gender)), $section->label(),
                        $student->admitted_on->toDateString(), (string) __(ucfirst($student->status))]];
            }
        }

        usort($rows, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return new ReportTable(
            $this->title(),
            $year?->name,
            [new ReportColumn((string) __('Number')), new ReportColumn((string) __('Name')), new ReportColumn((string) __('Gender')),
                new ReportColumn((string) __('Class')), new ReportColumn((string) __('Admitted'), 'date'), new ReportColumn((string) __('Status'))],
            array_column($rows, 'cells'),
            $rows === [] ? null : [(string) __('Total'), (string) trans_choice(':count student|:count students', count($rows), ['count' => count($rows)]), null, null, null, null],
        );
    }
}
