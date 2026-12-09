<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Fees\Models\Payment;
use Modules\Fees\Payments;
use Modules\Fees\Receipts;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/** Taking payments, printing receipts, voiding them. Only for students the person may see. */
final class PaymentController extends Controller
{
    public function __construct(
        private readonly Payments $payments,
        private readonly Receipts $receipts,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function store(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->scope->canSee($user, $student) || abort(404);
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => ['nullable', 'string', 'max:60'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
            'split' => ['nullable', 'array', 'max:100'],
            'split.*.charge' => ['required', 'string'],
            'split.*.amount' => ['required', 'string', 'max:20'],
            // The cashier confirms that money above what is owed is wanted (it then waits for the owner).
            'extra' => ['nullable', 'boolean'],
        ]);
        $currency = $this->school()->currency;
        $amount = Money::parse((string) $data['amount'], $currency) ?? throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        $split = null;

        if (isset($data['split'])) {
            $split = [];

            foreach (array_values((array) $data['split']) as $i => $line) {
                $split[] = ['charge' => (string) $line['charge'], 'amount' => Money::parse((string) $line['amount'], $currency)
                    ?? throw ValidationException::withMessages(["split.$i.amount" => __('Enter an amount above 0.')])];
            }
        }

        $reference = isset($data['reference']) ? trim((string) $data['reference']) : null;
        $payment = $this->payments->take($student, $amount, (string) $data['method'], $reference === '' ? null : $reference, (string) $data['paid_on'],
            isset($data['note']) ? trim((string) $data['note']) : null, $split, $this->access->membership($user)?->id,
            (bool) ($data['extra'] ?? false));

        return response()->json($this->present($payment), 201);
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        $this->visible($request, $payment);
        $paper = (string) ($request->validate(['paper' => ['nullable', Rule::in(Receipts::PAPERS)]])['paper'] ?? 'A4');

        return response($this->receipts->pdf($this->school(), $payment, $paper === 'R80' ? 'R80' : ($paper === 'Letter' ? 'Letter' : 'A4')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.(Str::slug($payment->receipt_no) ?: 'receipt').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function void(Request $request, Payment $payment): JsonResponse
    {
        $this->visible($request, $payment);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->payments->void($payment, trim((string) $data['reason']), $this->access->membership($this->currentUser($request))?->id);

        return response()->json($this->present($payment->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Payment $payment): array
    {
        $currency = $this->school()->currency;

        return [
            'id' => $payment->ulid, 'receipt_no' => $payment->receipt_no, 'amount' => Money::toDecimal($payment->amount, $currency),
            'balance_after' => Money::toDecimal($payment->balance_after, $currency), 'method' => $payment->method, 'reference' => $payment->reference,
            'paid_on' => $payment->paid_on->toDateString(), 'note' => $payment->note,
            'advance' => Money::toDecimal($payment->advance, $currency), 'advance_status' => $payment->advance_status,
            'voided' => $payment->voided_at === null ? null : ['at' => $payment->voided_at->toIso8601String(), 'reason' => $payment->void_reason],
        ];
    }

    private function visible(Request $request, Payment $payment): void
    {
        $student = Student::query()->withTrashed()->find($payment->student_id);
        $student !== null && $this->scope->canSee($this->currentUser($request), $student) || abort(404);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
