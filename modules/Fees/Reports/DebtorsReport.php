<?php

declare(strict_types=1);

namespace Modules\Fees\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Modules\Fees\Debtors;

/** Every student who owes, most overdue first (same list as the debtors page). */
final class DebtorsReport implements ReportDefinition
{
    public function __construct(private readonly Debtors $debtors, private readonly CurrentSchool $context) {}

    public function key(): string
    {
        return 'fees.debtors';
    }

    public function feature(): string
    {
        return 'fees';
    }

    public function permission(): string
    {
        return 'fees.view';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return (string) __('Debtors');
    }

    public function description(): string
    {
        return (string) __('Students who owe fees, most overdue first.');
    }

    public function filters(): array
    {
        return ['section'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $list = $this->debtors->list($viewer, ['section' => $filters->sectionId]);
        $school = $this->context->get() ?? abort(404);

        return new ReportTable(
            $this->title(),
            (string) __('On :date', ['date' => SchoolDates::day($school, $this->debtors->today())]),
            [new ReportColumn((string) __('Name')), new ReportColumn((string) __('Number')), new ReportColumn((string) __('Class')),
                new ReportColumn((string) __('Owed'), 'money'), new ReportColumn((string) __('Overdue'), 'money'), new ReportColumn((string) __('Oldest overdue fee'), 'date')],
            array_map(fn (array $r): array => [$r['student']->fullName(), (string) $r['student']->student_no, $r['place'], $r['owed'], $r['overdue'], $r['oldest_due']], $list['rows']),
            $list['rows'] === [] ? null : [(string) __('Total'), null, null, $list['totals']['owed'], $list['totals']['overdue'], null],
        );
    }
}
