<?php

declare(strict_types=1);

namespace Modules\Payroll\Reports;

use App\Access\Access;
use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Modules\Payroll\Models\PayrollRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\PayrollDesk;

/** The owner's payroll totals: approved months whose pay period starts in the range (D153: the owner only). */
final class PayrollTotalsReport implements ReportDefinition
{
    public function __construct(private readonly Access $access, private readonly PayrollDesk $desk, private readonly CurrentSchool $context) {}

    public function key(): string
    {
        return 'payroll.totals';
    }

    public function feature(): string
    {
        return 'payroll';
    }

    public function permission(): string
    {
        return 'payroll.manage';
    }

    public function allows(User $viewer): bool
    {
        return $this->access->isOwner($viewer);
    }

    public function title(): string
    {
        return (string) __('Payroll totals');
    }

    public function description(): string
    {
        return (string) __('Approved payroll per month: staff paid, gross, deductions and net.');
    }

    public function filters(): array
    {
        return ['range'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $from = (string) $filters->from;
        $to = (string) $filters->to;
        $runs = PayrollRun::query()->where('status', 'approved')->whereBetween('period_from', [$from, $to])
            ->orderBy('period_from')->get();
        $staff = Payslip::query()->whereIn('payroll_run_id', $runs->pluck('id'))->selectRaw('payroll_run_id, count(*) as n')
            ->groupBy('payroll_run_id')->pluck('n', 'payroll_run_id');
        $rows = [];

        foreach ($runs as $run) {
            $rows[] = [$this->desk->monthName($run), (int) $staff->get($run->id, 0), $run->gross, $run->deductions, $run->net];
        }

        $school = $this->context->get() ?? abort(404);

        return new ReportTable(
            $this->title(),
            SchoolDates::day($school, $from).' – '.SchoolDates::day($school, $to),
            [new ReportColumn((string) __('Month')), new ReportColumn((string) __('Staff paid'), 'number'), new ReportColumn((string) __('Gross'), 'money'),
                new ReportColumn((string) __('Deductions'), 'money'), new ReportColumn((string) __('Net'), 'money')],
            $rows,
            $rows === [] ? null : [(string) __('Total'), null, (int) $runs->sum('gross'), (int) $runs->sum('deductions'), (int) $runs->sum('net')],
        );
    }
}
