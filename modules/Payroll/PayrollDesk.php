<?php

declare(strict_types=1);

namespace Modules\Payroll;

use App\Access\Access;
use App\Calendar\EthiopianDate;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Calendar\SchoolCalendar;
use Modules\Leave\LeaveBook;
use Modules\Payroll\Models\PayItem;
use Modules\Payroll\Models\PayrollRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\StaffPay;
use Modules\Payroll\Models\StaffPayItem;
use Modules\Staff\Models\StaffProfile;

/** Monthly payroll: owner only (D153); absence cut (D154, D161); the school's rules (D155); payslips (D156). */
final class PayrollDesk
{
    public const PAYSLIP_READY = 'payroll.payslip';

    /** Ethiopian month names (names of the calendar; the same in every language of the app). */
    public const EC_MONTHS = ['Meskerem', 'Tikimt', 'Hidar', 'Tahsas', 'Tir', 'Yekatit', 'Megabit', 'Miyazya', 'Ginbot', 'Sene', 'Hamle', 'Nehase'];

    public function __construct(
        private readonly Access $access,
        private readonly SchoolCalendar $calendar,
        private readonly LeaveBook $leave,
        private readonly Notifier $notifier,
        private readonly CurrentSchool $context,
    ) {}

    /** Only the owner runs payroll (D153), even if a role were given the right. */
    public function ownerOnly(User $user): void
    {
        $this->access->isOwner($user) || abort(403);
    }

    /**
     * First and last Gregorian day of a school month: an E.C. money month in Ethiopian-calendar schools (D10).
     *
     * @return array{0: string, 1: string}
     */
    public function bounds(School $school, int $year, int $month): array
    {
        if ($month < 1 || $month > 12 || $year < 1900 || $year > 2200) {
            throw ValidationException::withMessages(['month' => __('Choose a month.')]);
        }

        if ($school->calendar === 'ethiopian') {
            [$from, $to] = EthiopianDate::moneyMonth($year, $month);

            return [$from->toDateString(), $to->toDateString()];
        }

        $first = CarbonImmutable::create($year, $month, 1) ?? throw ValidationException::withMessages(['month' => __('Choose a month.')]);

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /**
     * This month in the school's calendar.
     *
     * @return array{0: int, 1: int} year, month
     */
    public function thisMonth(School $school): array
    {
        $today = CarbonImmutable::now($school->timezone);

        if ($school->calendar !== 'ethiopian') {
            return [$today->year, $today->month];
        }

        $e = EthiopianDate::fromGregorian($today);

        // Pagume belongs to the 12th money month (D10).
        return [$e->year, min(12, $e->month)];
    }

    /** Makes a month's draft payroll (one per month). */
    public function open(School $school, int $year, int $month): PayrollRun
    {
        [$from, $to] = $this->bounds($school, $year, $month);

        if (PayrollRun::query()->where('year', $year)->where('month', $month)->exists()) {
            throw ValidationException::withMessages(['month' => __('This month already has a payroll.')]);
        }

        [$thisYear, $thisMonth] = $this->thisMonth($school);

        if ($year * 12 + $month > $thisYear * 12 + $thisMonth) {
            throw ValidationException::withMessages(['month' => __('Payroll can be made for this month or earlier months only.')]);
        }

        return DB::transaction(function () use ($year, $month, $from, $to): PayrollRun {
            $run = PayrollRun::query()->create(['year' => $year, 'month' => $month, 'period_from' => $from, 'period_to' => $to,
                'working_days' => count($this->calendar->openDaysBetween($from, $to)), 'status' => 'draft']);
            $this->fill($run);

            return $run;
        });
    }

    /** Works the draft out again from today's setup and leave; days the owner typed stay. */
    public function refresh(PayrollRun $run): PayrollRun
    {
        $this->draftOnly($run);

        return DB::transaction(function () use ($run): PayrollRun {
            $fresh = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->draftOnly($fresh);
            $fresh->update(['working_days' => count($this->calendar->openDaysBetween($fresh->period_from->toDateString(), $fresh->period_to->toDateString()))]);
            $this->fill($fresh);

            return $fresh;
        });
    }

    /** The owner adds unpaid days for one person (D161). */
    public function setExtraDays(Payslip $slip, int $days): Payslip
    {
        return DB::transaction(function () use ($slip, $days): Payslip {
            $run = PayrollRun::query()->whereKey($slip->payroll_run_id)->lockForUpdate()->firstOrFail();
            $this->draftOnly($run);

            if ($days < 0 || $days > $run->working_days) {
                throw ValidationException::withMessages(['extra_days' => __('Unpaid days must be from 0 to :max.', ['max' => $run->working_days])]);
            }

            $slip->update(['extra_days' => $days]);
            $this->fill($run);

            return $slip->refresh();
        });
    }

    /** Approves and locks the month; each person is told their payslip is ready (D153, D156). */
    public function approve(User $owner, PayrollRun $run): PayrollRun
    {
        $approved = DB::transaction(function () use ($owner, $run): PayrollRun {
            $fresh = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->draftOnly($fresh);
            $slips = Payslip::query()->where('payroll_run_id', $fresh->id)->get();

            if ($slips->isEmpty()) {
                throw ValidationException::withMessages(['run' => __('Nobody is on this payroll. Set staff pay first.')]);
            }

            $short = $slips->first(fn (Payslip $s): bool => $s->net < 0);

            if ($short instanceof Payslip) {
                throw ValidationException::withMessages(['run' => __(':name: deductions are more than the pay. Fix it before approving.', ['name' => $short->name])]);
            }

            $fresh->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $owner->id]);

            return $fresh;
        });

        $people = Membership::query()->whereIn('id', Payslip::query()->where('payroll_run_id', $approved->id)->select('membership_id'))
            ->pluck('user_id')->map(intval(...))->all();
        $this->notifier->send(self::PAYSLIP_READY, array_values($people), Message::lang('payroll.notify.title', 'payroll.notify.body',
            ['month' => $this->monthName($approved)], '/payslips'));

        return $approved;
    }

    public function remove(PayrollRun $run): void
    {
        DB::transaction(function () use ($run): void {
            $fresh = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $this->draftOnly($fresh);
            $fresh->delete();
        });
    }

    /** Is a day inside an approved month? (Approved leave there cannot be cancelled.) */
    public function paidDay(string $from, string $to): bool
    {
        return PayrollRun::query()->where('status', 'approved')->where('period_from', '<=', $to)->where('period_to', '>=', $from)->exists();
    }

    /** "October 2026" or "Tikimt 2019" — used in alerts and payslips. */
    public function monthName(PayrollRun $run): string
    {
        $school = School::query()->findOrFail($this->context->idOrFail());

        return $school->calendar === 'ethiopian'
            ? self::EC_MONTHS[$run->month - 1].' '.$run->year.' '.__('E.C.')
            : CarbonImmutable::parse(sprintf('%04d-%02d-01', $run->year, $run->month))->translatedFormat('F Y');
    }

    /**
     * Items of one person, in order, ready for the calculator.
     *
     * @param  Collection<int, PayItem>  $items  active items in order
     * @param  Collection<int, StaffPayItem>  $own  this person's rows, by pay_item_id
     * @return list<array{name: string, kind: 'allowance'|'deduction', method: string, value: int, cap: int|null}>
     */
    public static function itemsOf(Collection $items, Collection $own): array
    {
        $out = [];

        foreach ($items as $item) {
            $mine = $own->get($item->id);

            if (! $item->active || ($mine instanceof StaffPayItem && $mine->excluded) || (! $item->for_everyone && ! $mine instanceof StaffPayItem)) {
                continue;
            }

            $out[] = ['name' => $item->name, 'kind' => $item->kind === 'deduction' ? 'deduction' : 'allowance', 'method' => $item->method,
                'value' => $mine instanceof StaffPayItem && $mine->value !== null ? $mine->value : $item->value, 'cap' => $item->cap];
        }

        return $out;
    }

    private function fill(PayrollRun $run): void
    {
        $from = $run->period_from->toDateString();
        $to = $run->period_to->toDateString();
        $items = PayItem::query()->where('active', true)->orderBy('position')->orderBy('id')->get();
        $pays = StaffPay::query()->where('on_payroll', true)
            ->whereIn('membership_id', Membership::query()->where('status', Membership::STATUS_ACTIVE)->select('id'))->get();
        $own = StaffPayItem::query()->whereIn('staff_pay_id', $pays->pluck('id'))->get()->groupBy('staff_pay_id');
        $existing = Payslip::query()->where('payroll_run_id', $run->id)->get()->keyBy('membership_id');
        $openDays = $this->calendar->openDaysBetween($from, $to);
        $checkins = StaffAttendance::query()->whereBetween('on_date', [$from, $to])->get(['membership_id', 'on_date'])
            ->groupBy('membership_id')->map(fn (Collection $rows): array => $rows->map(fn (StaffAttendance $a): string => $a->on_date->toDateString())->all());
        // The hint makes sense only where staff check in at all.
        $usesCheckins = $checkins->isNotEmpty();
        $names = Membership::query()->with('user:id,name')->whereIn('id', $pays->pluck('membership_id'))->get()->keyBy('id');
        $jobs = StaffProfile::query()->whereIn('membership_id', $pays->pluck('membership_id'))->pluck('job_title', 'membership_id');
        $kept = [];
        $totals = ['gross' => 0, 'deductions' => 0, 'net' => 0];

        foreach ($pays as $pay) {
            $previous = $existing->get($pay->membership_id);
            $extra = min($previous instanceof Payslip ? $previous->extra_days : 0, $run->working_days);
            $leaveDays = $this->leave->unpaidDays($pay->membership_id, $from, $to);
            $result = PayCalculator::pay($pay->basic, $run->working_days, $leaveDays + $extra,
                self::itemsOf($items, ($own->get($pay->id) ?? collect())->keyBy('pay_item_id')));
            $missing = $usesCheckins ? count(array_diff($openDays, $checkins->get($pay->membership_id) ?? [])) : 0;
            $values = ['name' => (string) $names->get($pay->membership_id)?->user?->name, 'job_title' => $jobs->get($pay->membership_id),
                'basic' => $pay->basic, 'leave_days' => $leaveDays, 'extra_days' => $extra, 'missing_checkins' => $missing,
                'absence_cut' => $result['cut'], 'lines' => $result['lines'], 'gross' => $result['gross'], 'deductions' => $result['deductions'],
                'net' => $result['net']];

            if ($previous instanceof Payslip) {
                $previous->update($values);
            } else {
                Payslip::query()->create($values + ['payroll_run_id' => $run->id, 'membership_id' => $pay->membership_id]);
            }

            $kept[] = $pay->membership_id;
            $totals['gross'] += $result['gross'];
            $totals['deductions'] += $result['deductions'];
            $totals['net'] += $result['net'];
        }

        // People taken off the payroll since the last time.
        Payslip::query()->where('payroll_run_id', $run->id)->whereNotIn('membership_id', $kept)->delete();
        $run->update($totals);
    }

    private function draftOnly(PayrollRun $run): void
    {
        $run->status === 'draft' || throw ValidationException::withMessages(['run' => __('This payroll is approved and locked.')]);
    }
}
