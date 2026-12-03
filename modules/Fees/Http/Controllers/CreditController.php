<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Credits;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Extra money and refunds (D92, D108): what waits for the owner, the owner's decisions, refund
 * requests (accountant) and paying refunds out (cashier). Only students the person may see.
 */
final class CreditController extends Controller
{
    public function __construct(
        private readonly Credits $credits,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly CurrentSchool $context,
        private readonly SchoolSettings $settings,
        private readonly ActivityLog $activity,
    ) {}

    /** Everything waiting: extra money and refunds for the owner, approved refunds to pay out. */
    public function waiting(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $visible = $this->scope->apply(Student::query()->withTrashed(), $user)->select('id');
        $money = fn (int $minor): string => Money::toDecimal($minor, $this->school()->currency);
        $names = fn (array $ids) => Student::query()->withTrashed()->whereIn('id', $ids)->get()->keyBy('id');
        $advances = Payment::query()->whereNull('voided_at')->where('advance_status', 'waiting')->whereIn('student_id', $visible)->orderBy('id')->get();
        $refunds = Refund::query()->whereIn('status', ['waiting', 'approved'])->whereIn('student_id', $visible)->orderBy('id')->get();
        $students = $names([...$advances->pluck('student_id')->all(), ...$refunds->pluck('student_id')->all()]);
        $who = fn (int $id): array => ['id' => $students->get($id)?->ulid, 'name' => $students->get($id)?->fullName() ?? '',
            'number' => $students->get($id)->student_no ?? ''];

        return response()->json([
            'today' => now($this->school()->timezone)->toDateString(),
            'advances' => $advances->map(fn (Payment $p): array => ['id' => $p->ulid, 'receipt_no' => $p->receipt_no, 'amount' => $money($p->advance),
                'paid_on' => $p->paid_on->toDateString(), 'student' => $who($p->student_id)])->values()->all(),
            'refunds' => $refunds->map(fn (Refund $r): array => $this->presentRefund($r) + ['student' => $who($r->student_id)])->values()->all(),
        ]);
    }

    public function approveAdvance(Request $request, Payment $payment): JsonResponse
    {
        $this->ownerOnly($request);
        $this->visible($request, $payment->student_id);
        $this->credits->approveAdvance($payment, $this->membership($request));

        return response()->json(['ok' => true]);
    }

    public function refuseAdvance(Request $request, Payment $payment): JsonResponse
    {
        $this->ownerOnly($request);
        $this->visible($request, $payment->student_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $refund = $this->credits->refuseAdvance($payment, trim((string) $data['reason']), $this->membership($request));

        return response()->json($this->presentRefund($refund));
    }

    public function requestRefund(Request $request, Student $student): JsonResponse
    {
        $this->visible($request, $student->id);
        $data = $request->validate(['amount' => ['required', 'string', 'max:20'], 'reason' => ['required', 'string', 'max:255']]);
        $amount = Money::parse((string) $data['amount'], $this->school()->currency) ?? throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);

        return response()->json($this->presentRefund($this->credits->requestRefund($student, $amount, trim((string) $data['reason']), $this->membership($request))), 201);
    }

    public function decideRefund(Request $request, Refund $refund): JsonResponse
    {
        $this->ownerOnly($request);
        $this->visible($request, $refund->student_id);
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        $this->credits->decideRefund($refund, (bool) $data['approve'], $this->membership($request));

        return response()->json($this->presentRefund($refund->refresh()));
    }

    public function paidOut(Request $request, Refund $refund): JsonResponse
    {
        $this->visible($request, $refund->student_id);
        $data = $request->validate(['method' => ['required', Rule::in(Payment::METHODS)], 'reference' => ['nullable', 'string', 'max:60'],
            'paid_on' => ['required', 'date_format:Y-m-d']]);
        $reference = isset($data['reference']) ? trim((string) $data['reference']) : null;
        $this->credits->markPaid($refund, (string) $data['method'], $reference === '' ? null : $reference, (string) $data['paid_on'], $this->membership($request));

        return response()->json($this->presentRefund($refund->refresh()));
    }

    /** The fee lock (D97): off at first; when on, results are held while more than the minimum is overdue. */
    public function lock(): JsonResponse
    {
        return response()->json($this->presentLock());
    }

    public function saveLock(Request $request): JsonResponse
    {
        // Hiding results is a big decision: the right alone is not enough (D109).
        $this->access->isOwner($this->currentUser($request)) || abort(403, __('Only the owner turns the fee lock on or off.'));
        $data = $request->validate(['on' => ['required', 'boolean'], 'minimum' => ['required', 'string', 'max:20']]);
        // 0 is allowed here: any overdue amount then holds the results.
        $minor = Money::parse((string) $data['minimum'], $this->school()->currency)
            ?? throw ValidationException::withMessages(['minimum' => __('Write an amount, like 500.00 (no commas).')]);
        $before = $this->presentLock();
        $this->settings->update(['fees.lock_on' => (bool) $data['on'], 'fees.lock_min' => $minor]);
        $after = $this->presentLock();
        $this->activity->record('fees.lock_saved', ['type' => 'fee_plan', 'id' => null, 'label' => (string) __('Fee lock')],
            ['on' => ['old' => $before['on'], 'new' => $after['on']], 'minimum' => ['old' => $before['minimum'], 'new' => $after['minimum']]]);

        return response()->json($after);
    }

    /**
     * @return array{on: bool, minimum: string}
     */
    private function presentLock(): array
    {
        return ['on' => $this->settings->bool('fees.lock_on'), 'minimum' => Money::toDecimal($this->settings->int('fees.lock_min'), $this->school()->currency)];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentRefund(Refund $r): array
    {
        return ['id' => $r->ulid, 'kind' => $r->kind, 'amount' => Money::toDecimal($r->amount, $this->school()->currency), 'reason' => $r->reason,
            'status' => $r->status, 'asked_on' => $r->created_at?->toIso8601String(), 'method' => $r->method, 'reference' => $r->reference,
            'paid_on' => $r->paid_on?->toDateString()];
    }

    /** Extra money and refunds need the owner (D92, brief): the right alone is not enough. */
    private function ownerOnly(Request $request): void
    {
        $this->access->isOwner($this->currentUser($request)) || abort(403, __('Only the owner decides on extra money and refunds.'));
    }

    private function visible(Request $request, int $studentId): void
    {
        $student = Student::query()->withTrashed()->find($studentId);
        $student !== null && $this->scope->canSee($this->currentUser($request), $student) || abort(404);
    }

    private function membership(Request $request): ?int
    {
        return $this->access->membership($this->currentUser($request))?->id;
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
