<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolBrand;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Payroll\Models\PayrollRun;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\PayrollDesk;

/** Monthly payroll (owner only, D153), payroll totals, and each person's own payslips (D156). */
final class RunController extends Controller
{
    public function __construct(
        private readonly PayrollDesk $desk,
        private readonly Access $access,
        private readonly CurrentSchool $context,
        private readonly PdfRenderer $pdf,
        private readonly SchoolBrand $brand,
    ) {}

    /** The months, newest first, with totals (the payroll totals report). */
    public function index(Request $request): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $school = $this->school();
        [$year, $month] = $this->desk->thisMonth($school);

        return response()->json(['currency' => $school->currency, 'calendar' => $school->calendar, 'this_month' => ['year' => $year, 'month' => $month],
            'data' => array_values(PayrollRun::query()->orderByDesc('year')->orderByDesc('month')->get()
                ->map(fn (PayrollRun $r): array => $this->summary($r, $school))->all())]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $data = $request->validate(['year' => ['required', 'integer'], 'month' => ['required', 'integer']]);
        $run = $this->desk->open($this->school(), (int) $data['year'], (int) $data['month']);

        return response()->json(['id' => $run->ulid], 201);
    }

    public function show(Request $request, PayrollRun $run): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $school = $this->school();

        return response()->json($this->summary($run, $school) + ['slips' => array_values(Payslip::query()->where('payroll_run_id', $run->id)
            ->orderBy('name')->get()->map(fn (Payslip $s): array => $this->slip($s, $school))->all())]);
    }

    public function refresh(Request $request, PayrollRun $run): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $this->desk->refresh($run);

        return $this->show($request, $run->refresh());
    }

    public function extraDays(Request $request, Payslip $payslip): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $days = (int) $request->validate(['extra_days' => ['required', 'integer', 'min:0', 'max:31']])['extra_days'];
        $this->desk->setExtraDays($payslip, $days);

        return response()->json(['ok' => true]);
    }

    public function approve(Request $request, PayrollRun $run): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->desk->ownerOnly($user);
        $this->desk->approve($user, $run);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, PayrollRun $run): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $this->desk->remove($run);

        return response()->json(['ok' => true]);
    }

    /** My own approved payslips (D156). */
    public function mine(Request $request): JsonResponse
    {
        $membership = $this->access->membership($this->currentUser($request)) ?? abort(403);
        $school = $this->school();
        $slips = Payslip::query()->where('membership_id', $membership->id)
            ->whereIn('payroll_run_id', PayrollRun::query()->where('status', 'approved')->select('id'))->get();
        $runs = PayrollRun::query()->whereIn('id', $slips->pluck('payroll_run_id'))->get()->keyBy('id');

        return response()->json(['currency' => $school->currency, 'data' => array_values($slips->sortByDesc(fn (Payslip $s): int => ($runs[$s->payroll_run_id]->year ?? 0) * 12
            + ($runs[$s->payroll_run_id]->month ?? 0))->values()->map(fn (Payslip $s): array => $this->slip($s, $school)
            + ['month' => isset($runs[$s->payroll_run_id]) ? $this->desk->monthName($runs[$s->payroll_run_id]) : ''])->all())]);
    }

    /** One payslip as a PDF: the owner, or the person once approved (D156). */
    public function pdf(Request $request, Payslip $payslip): Response
    {
        $user = $this->currentUser($request);
        $run = PayrollRun::query()->findOrFail($payslip->payroll_run_id);
        $own = $this->access->membership($user)?->id === $payslip->membership_id && $run->status === 'approved';
        $own || $this->access->isOwner($user) || abort(404);
        $school = $this->school();
        $money = fn (int $minor): string => Money::format($minor, $school->currency);
        $html = view('payroll::payslip', ['school' => ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $this->brand->logoDataUri($school)],
            'month' => $this->desk->monthName($run), 'draft' => $run->status !== 'approved', 's' => $payslip, 'money' => $money,
            'period' => SchoolDates::day($school, $run->period_from->toDateString()).' – '.SchoolDates::day($school, $run->period_to->toDateString()),
            'workingDays' => $run->working_days])->render();

        return response($this->pdf->render([$html], 'A4', (string) __('Payslip')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug('payslip '.$payslip->name.' '.$run->year.' '.$run->month).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PayrollRun $run, School $school): array
    {
        return ['id' => $run->ulid, 'year' => $run->year, 'month' => $run->month, 'name' => $this->desk->monthName($run),
            'period_from' => $run->period_from->toDateString(), 'period_to' => $run->period_to->toDateString(), 'working_days' => $run->working_days,
            'status' => $run->status, 'people' => Payslip::query()->where('payroll_run_id', $run->id)->count(),
            'gross' => Money::toDecimal($run->gross, $school->currency), 'deductions' => Money::toDecimal($run->deductions, $school->currency),
            'net' => $this->signed($run->net, $school->currency), 'approved_at' => $run->approved_at?->toIso8601ZuluString()];
    }

    /**
     * @return array<string, mixed>
     */
    private function slip(Payslip $s, School $school): array
    {
        $c = $school->currency;

        return ['id' => $s->ulid, 'name' => $s->name, 'job_title' => $s->job_title, 'basic' => Money::toDecimal($s->basic, $c),
            'leave_days' => $s->leave_days, 'extra_days' => $s->extra_days, 'missing_checkins' => $s->missing_checkins,
            'absence_cut' => Money::toDecimal($s->absence_cut, $c),
            'lines' => array_map(fn (array $l): array => ['name' => $l['name'], 'kind' => $l['kind'], 'amount' => Money::toDecimal($l['amount'], $c)], $s->lines),
            'gross' => Money::toDecimal($s->gross, $c), 'deductions' => Money::toDecimal($s->deductions, $c), 'net' => $this->signed($s->net, $c)];
    }

    private function signed(int $minor, string $currency): string
    {
        return ($minor < 0 ? '-' : '').Money::toDecimal(abs($minor), $currency);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
