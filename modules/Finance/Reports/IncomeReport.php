<?php

declare(strict_types=1);

namespace Modules\Finance\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Finance\FinanceReport;

/** Income vs expenses per month (same numbers as the finance page). */
final class IncomeReport implements ReportDefinition
{
    public function __construct(private readonly FinanceReport $finance, private readonly CurrentSchool $context) {}

    public function key(): string
    {
        return 'finance.income';
    }

    public function feature(): string
    {
        return 'finance';
    }

    public function permission(): string
    {
        return 'finance.view';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return (string) __('Income vs expenses');
    }

    public function description(): string
    {
        return (string) __('Money in and out per month, and what is left.');
    }

    public function filters(): array
    {
        return ['range'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $from = (string) $filters->from;
        $to = (string) $filters->to;
        $data = $this->finance->build($from, $to);
        $t = $data['totals'];
        $rows = [];

        foreach ($data['months'] as $i => $month) {
            $rows[] = [CarbonImmutable::parse($month.'-01')->translatedFormat('F Y'), $t['income'][$i], $t['expenses'][$i], $t['net'][$i]];
        }

        $school = $this->context->get() ?? abort(404);

        return new ReportTable(
            $this->title(),
            SchoolDates::day($school, $from).' – '.SchoolDates::day($school, $to),
            [new ReportColumn((string) __('Month')), new ReportColumn((string) __('Income'), 'money'), new ReportColumn((string) __('Expenses'), 'money'),
                new ReportColumn((string) __('Left'), 'money')],
            $rows,
            [(string) __('Total'), $t['income_total'], $t['expenses_total'], $t['net_total']],
        );
    }
}
