<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\StudentCharge;
use Modules\Fees\Receipts;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/** Fees of one child for the parent portal: what is owed, and the receipts (own children only). */
final class ParentFeesController extends Controller
{
    public function __construct(
        private readonly Families $families,
        private readonly Receipts $receipts,
        private readonly CurrentSchool $context,
    ) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        $this->families->mayView($this->currentUser($request), $student->id, allowSelf: false) || abort(404);
        $school = School::query()->findOrFail($this->context->idOrFail());
        $today = now($school->timezone)->toDateString();
        $money = fn (int $minor): string => Money::toDecimal($minor, $school->currency);
        $charges = StudentCharge::query()->where('student_id', $student->id)->whereNull('cancelled_at')->orderBy('due_on')->orderBy('id')->get();

        return response()->json([
            'currency' => $school->currency,
            'name' => trim($student->first_name.' '.$student->last_name),
            'owed' => $money((int) $charges->sum(fn (StudentCharge $c): int => $c->balance())),
            'charges' => $charges->map(fn (StudentCharge $c): array => ['description' => $c->description, 'due_on' => $c->due_on->toDateString(),
                'amount' => $money($c->amount - $c->discount), 'paid' => $money($c->paid), 'balance' => $money($c->balance()),
                'late' => $c->balance() > 0 && $c->due_on->toDateString() < $today])->values()->all(),
            'payments' => Payment::query()->where('student_id', $student->id)->orderByDesc('paid_on')->orderByDesc('id')->get()
                ->map(fn (Payment $p): array => ['id' => $p->ulid, 'receipt_no' => $p->receipt_no, 'amount' => $money($p->amount),
                    'paid_on' => $p->paid_on->toDateString(), 'method' => $p->method, 'voided' => $p->voided_at !== null])->values()->all(),
        ]);
    }

    public function receipt(Request $request, Student $student, Payment $payment): Response
    {
        ($this->families->mayView($this->currentUser($request), $student->id, allowSelf: false) && $payment->student_id === $student->id) || abort(404);

        return response($this->receipts->pdf(School::query()->findOrFail($this->context->idOrFail()), $payment, 'A4'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.(Str::slug($payment->receipt_no) ?: 'receipt').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
