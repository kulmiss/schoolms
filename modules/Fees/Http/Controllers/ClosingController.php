<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Closings;
use Modules\Fees\Models\CashierClosing;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;
use Modules\Fees\Payments;
use Modules\Students\Models\Student;

/**
 * Cashier daily closing (D110–D112): the cashier's own day, closing it, and the list of closings
 * (everyone's for people who may reopen a day, else only one's own).
 */
final class ClosingController extends Controller
{
    /** The longest range the closings list shows at once. */
    private const MAX_RANGE_DAYS = 93;

    public function __construct(
        private readonly Closings $closings,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    /** One day of the cashier's own money: receipts, cash given back, expected cash, and its closing. */
    public function day(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $me = $this->access->membership($user)->id ?? abort(403);
        $day = $this->dayFrom($request);
        $money = fn (int $minor): string => Money::toDecimal($minor, $this->school()->currency);
        $receipts = Payment::query()->where('received_by', $me)->whereDate('paid_on', $day)->orderBy('id')->get();
        $names = Student::query()->withTrashed()->whereIn('id', $receipts->pluck('student_id')->all())->get()->keyBy('id');
        $out = Refund::query()->where('paid_by', $me)->whereDate('paid_on', $day)->where('status', 'paid')->orderBy('id')->get();
        $outNames = Student::query()->withTrashed()->whereIn('id', $out->pluck('student_id')->all())->get()->keyBy('id');
        $totals = $this->closings->totals($me, $day);
        $active = $this->closings->active($me, $day);

        return response()->json([
            'day' => $day,
            'today' => $this->today(),
            'totals' => ['receipts' => $totals['receipts'], 'cash' => $money($totals['cash']), 'bank' => $money($totals['bank']),
                'mobile' => $money($totals['mobile']), 'cash_out' => $money($totals['cash_out']), 'expected_cash' => $money($totals['expected_cash'])],
            'receipts' => $receipts->map(fn (Payment $p): array => ['id' => $p->ulid, 'receipt_no' => $p->receipt_no,
                'student' => $names->get($p->student_id)?->fullName() ?? '', 'method' => $p->method, 'reference' => $p->reference,
                'amount' => $money($p->amount), 'voided' => $p->voided_at !== null])->values()->all(),
            'cash_out' => $out->map(fn (Refund $r): array => ['id' => $r->ulid, 'student' => $outNames->get($r->student_id)?->fullName() ?? '',
                'method' => $r->method, 'reference' => $r->reference, 'amount' => $money($r->amount)])->values()->all(),
            'closing' => $active === null ? null : $this->present($active, [$me => $user->name]),
        ]);
    }

    public function close(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $me = $this->access->membership($user)->id ?? abort(403);
        $data = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'counted' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:255']]);
        // 0 is a real count (nothing in the drawer).
        $counted = Money::parse((string) $data['counted'], $this->school()->currency)
            ?? throw ValidationException::withMessages(['counted' => __('Enter the cash counted, like 2500.00 (no commas).')]);
        $reason = isset($data['reason']) ? trim((string) $data['reason']) : null;
        $closing = $this->closings->close($me, (string) $data['day'], $counted, $reason === '' ? null : $reason);

        return response()->json($this->present($closing, [$me => $user->name]), 201);
    }

    /** Closings in a date range, plus totals per cashier and days with money that nobody closed. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        // Default: this month so far (school date).
        $to = (string) ($data['to'] ?? $this->today());
        $from = (string) ($data['from'] ?? substr($to, 0, 8).'01');

        if ($from > $to) {
            throw ValidationException::withMessages(['to' => __('The end must be on or after the start.')]);
        }

        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => __('Choose at most :days days.', ['days' => self::MAX_RANGE_DAYS])]);
        }

        // People who may reopen a day see every cashier; others only themselves.
        $all = $this->access->can($user, 'fees.reopen_day');
        $me = $this->access->membership($user)->id ?? 0;
        $closings = CashierClosing::query()->when(! $all, fn ($q) => $q->where('membership_id', $me))
            ->whereDate('day', '>=', $from)->whereDate('day', '<=', $to)->orderByDesc('day')->orderBy('membership_id')->orderBy('id')->get();
        $days = Payment::query()->when(! $all, fn ($q) => $q->where('received_by', $me))->whereNotNull('received_by')->whereNull('voided_at')
            ->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw("received_by, date(paid_on) as day, count(*) as n, sum(case when method = 'cash' then amount else 0 end) as cash")
            ->groupBy('received_by', 'day')->get();
        $cashOut = Refund::query()->when(! $all, fn ($q) => $q->where('paid_by', $me))->whereNotNull('paid_by')->where('status', 'paid')
            ->where('method', 'cash')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw('paid_by, date(paid_on) as day, sum(amount) as total')->groupBy('paid_by', 'day')->get();
        // Expected cash right now, per cashier and day (to show closings whose day changed later).
        $live = [];

        foreach ($days as $d) {
            $key = $d->getAttribute('received_by').'|'.substr((string) $d->getAttribute('day'), 0, 10);
            $live[$key] = ($live[$key] ?? 0) + (int) $d->getAttribute('cash');
        }

        foreach ($cashOut as $r) {
            $key = $r->getAttribute('paid_by').'|'.substr((string) $r->getAttribute('day'), 0, 10);
            $live[$key] = ($live[$key] ?? 0) - (int) $r->getAttribute('total');
        }

        $names = $this->names([...$closings->pluck('membership_id')->all(), ...$closings->pluck('reopened_by')->filter()->all(),
            ...$days->pluck('received_by')->all()]);
        $money = fn (int $minor): string => Money::toDecimal($minor, $this->school()->currency);
        $active = $closings->whereNull('reopened_at');

        $closed = $active->mapWithKeys(fn (CashierClosing $c): array => [$c->membership_id.'|'.$c->day->toDateString() => true]);
        $unclosed = $days->reject(fn ($d): bool => $closed->has($d->getAttribute('received_by').'|'.substr((string) $d->getAttribute('day'), 0, 10)))
            ->map(fn ($d): array => ['cashier' => $names[(int) $d->getAttribute('received_by')] ?? '', 'day' => substr((string) $d->getAttribute('day'), 0, 10),
                'receipts' => (int) $d->getAttribute('n')])
            ->sortBy([['day', 'desc'], ['cashier', 'asc']])->values()->all();

        $perCashier = $active->groupBy('membership_id')->map(fn ($list, $id): array => ['cashier' => $names[(int) $id] ?? '',
            'days' => $list->count(), 'expected_cash' => $money((int) $list->sum('expected_cash')), 'counted_cash' => $money((int) $list->sum('counted_cash')),
            'difference' => $money((int) $list->sum('difference')), 'bank' => $money((int) $list->sum('bank')), 'mobile' => $money((int) $list->sum('mobile'))])
            ->sortBy('cashier')->values()->all();

        return response()->json([
            'from' => $from,
            'to' => $to,
            'all' => $all,
            'closings' => $closings->map(fn (CashierClosing $c): array => $this->present($c, $names,
                $live[$c->membership_id.'|'.$c->day->toDateString()] ?? 0))->values()->all(),
            'per_cashier' => $perCashier,
            'not_closed' => $unclosed,
        ]);
    }

    public function reopen(Request $request, CashierClosing $closing): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->closings->reopen($closing, trim((string) $data['reason']), $this->access->membership($this->currentUser($request))?->id);
        $fresh = $closing->refresh();

        return response()->json($this->present($fresh, $this->names([$fresh->membership_id, $fresh->reopened_by])));
    }

    /**
     * @param  array<int, string>  $names  membership id => name
     * @param  int|null  $expectedNow  expected cash of that day now (null = work it out)
     * @return array<string, mixed>
     */
    private function present(CashierClosing $c, array $names, ?int $expectedNow = null): array
    {
        $money = fn (int $minor): string => Money::toDecimal($minor, $this->school()->currency);
        // The day's money changed after closing (e.g. a receipt voided later): shown so the owner can check.
        $now = $c->reopened_at !== null ? $c->expected_cash
            : ($expectedNow ?? $this->closings->totals($c->membership_id, $c->day->toDateString())['expected_cash']);

        return ['id' => $c->ulid, 'cashier' => $names[$c->membership_id] ?? '', 'day' => $c->day->toDateString(), 'receipts' => $c->receipts,
            'expected_cash' => $money($c->expected_cash), 'counted_cash' => $money($c->counted_cash), 'difference' => $money($c->difference),
            'bank' => $money($c->bank), 'mobile' => $money($c->mobile), 'cash_out' => $money($c->cash_out), 'reason' => $c->reason,
            'closed_at' => $c->closed_at->toIso8601String(), 'changed_since' => $now !== $c->expected_cash,
            'reopened' => $c->reopened_at === null ? null : ['at' => $c->reopened_at->toIso8601String(),
                'by' => $c->reopened_by === null ? '' : ($names[$c->reopened_by] ?? ''), 'reason' => $c->reopen_reason]];
    }

    /**
     * @param  array<int, mixed>  $membershipIds
     * @return array<int, string>
     */
    private function names(array $membershipIds): array
    {
        return Membership::query()->withTrashed()->with('user')->whereIn('id', array_unique($membershipIds))->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => $m->user instanceof User ? $m->user->name : ''])->all();
    }

    private function dayFrom(Request $request): string
    {
        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = (string) ($data['day'] ?? $this->today());
        $today = $this->today();

        if ($day > $today || $day < Carbon::parse($today)->subDays(Payments::BACKDATE_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['day' => __('The date must be today or in the last :days days.', ['days' => Payments::BACKDATE_DAYS])]);
        }

        return $day;
    }

    private function today(): string
    {
        return Carbon::now($this->school()->timezone)->toDateString();
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
