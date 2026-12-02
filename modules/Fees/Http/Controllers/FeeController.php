<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Access\Access;
use App\Fees\FeeLock;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Search\NameSearch;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Fees\Charges;
use Modules\Fees\Credits;
use Modules\Fees\FeePlans;
use Modules\Fees\Models\Discount;
use Modules\Fees\Models\FeeStructure;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Fee setup (fee types, plans per class and year) and student accounts (what each student owes).
 * Amounts travel as plain decimal text ("1250.50") and are kept as whole minor units.
 */
final class FeeController extends Controller
{
    public function __construct(
        private readonly FeePlans $plans,
        private readonly Charges $charges,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly CurrentSchool $context,
        private readonly Credits $credits,
        private readonly FeeLock $feeLock,
    ) {}

    public function setup(Request $request): JsonResponse
    {
        $data = $request->validate(['year' => ['nullable', 'string']]);
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = isset($data['year']) ? $years->firstWhere('ulid', $data['year']) : ($years->firstWhere('is_current', true) ?? $years->first());

        if (isset($data['year']) && $year === null) {
            abort(404);
        }

        $currency = $this->currency();
        $structures = $year === null ? collect() : FeeStructure::query()->with('instalments')->where('academic_year_id', $year->id)->get();
        $typeIds = FeeType::query()->withTrashed()->pluck('ulid', 'id');
        $classIds = SchoolClass::query()->withTrashed()->pluck('ulid', 'id');

        return response()->json([
            'currency' => $currency,
            'year' => $year === null ? null : ['id' => $year->ulid, 'name' => $year->name, 'archived' => $year->isArchived(),
                'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()],
            'years' => $years->map(fn (AcademicYear $y): array => ['id' => $y->ulid, 'name' => $y->name, 'current' => (bool) $y->is_current])->values()->all(),
            'types' => FeeType::query()->orderBy('sort')->orderBy('name')->get()->map(fn (FeeType $t): array => $this->presentType($t))->values()->all(),
            'classes' => SchoolClass::query()->orderBy('sort')->orderBy('name')->get()
                ->map(fn (SchoolClass $c): array => ['id' => $c->ulid, 'name' => $c->name, 'level' => $c->level])->values()->all(),
            'plans' => $structures->map(fn (FeeStructure $s): array => [
                'id' => $s->ulid, 'class' => $classIds->get($s->class_id), 'type' => $typeIds->get($s->fee_type_id),
                'instalments' => $s->instalments->map(fn ($i): array => ['id' => $i->ulid, 'name' => $i->name,
                    'amount' => Money::toDecimal($i->amount, $currency), 'due_on' => $i->due_on->toDateString()])->values()->all(),
                'total' => Money::toDecimal((int) $s->instalments->sum('amount'), $currency),
            ])->values()->all(),
        ]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $this->validType($request, null);

        return response()->json($this->presentType(FeeType::query()->create($data)), 201);
    }

    public function updateType(Request $request, FeeType $type): JsonResponse
    {
        $type->update($this->validType($request, $type));

        return response()->json($this->presentType($type));
    }

    public function destroyType(FeeType $type): JsonResponse
    {
        if (FeeStructure::query()->where('fee_type_id', $type->id)->exists() || StudentCharge::query()->where('fee_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['type' => __('This fee type is used. Remove it from the fee plans first.')]);
        }

        $type->delete();

        return response()->json(null, 204);
    }

    public function savePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'string'], 'class' => ['required', 'string'], 'type' => ['required', 'string'],
            'instalments' => ['present', 'array'],
            'instalments.*.id' => ['nullable', 'string'],
            'instalments.*.name' => ['required', 'string', 'max:60'],
            'instalments.*.amount' => ['required', 'string', 'max:20'],
            'instalments.*.due_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $year = AcademicYear::query()->where('ulid', $data['year'])->first() ?? throw ValidationException::withMessages(['year' => __('Unknown school year.')]);
        $class = SchoolClass::query()->where('ulid', $data['class'])->first() ?? throw ValidationException::withMessages(['class' => __('Unknown class.')]);
        $type = FeeType::query()->where('ulid', $data['type'])->first() ?? throw ValidationException::withMessages(['type' => __('Unknown fee type.')]);
        $currency = $this->currency();
        $lines = [];

        foreach (array_values((array) $data['instalments']) as $i => $line) {
            $amount = Money::parse((string) $line['amount'], $currency)
                ?? throw ValidationException::withMessages(["instalments.$i.amount" => __('Enter an amount like :example.', ['example' => Money::toDecimal(150000, $currency)])]);
            $lines[] = ['id' => isset($line['id']) ? (string) $line['id'] : null, 'name' => trim((string) $line['name']), 'amount' => $amount,
                'due_on' => (string) $line['due_on']];
        }

        $result = $this->plans->save($year, $class, $type, $lines);

        return response()->json(['added' => $result['added'], 'kept' => $result['kept']] + $this->setup(new Request(['year' => $year->ulid]))->getData(true));
    }

    /** Charges every student of the year's plans (after moving students up, for example). */
    public function chargeYear(Request $request): JsonResponse
    {
        $data = $request->validate(['year' => ['required', 'string']]);
        $year = AcademicYear::query()->where('ulid', $data['year'])->first() ?? throw ValidationException::withMessages(['year' => __('Unknown school year.')]);
        $this->charges->writable($year);

        return response()->json(['added' => $this->charges->chargeYear($year)]);
    }

    /** Students to open an account for: by name or number, with what each still owes. */
    public function search(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:80']])['q'] ?? ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $query = $this->scope->apply(Student::query(), $user);
        NameSearch::apply($query, $q, ['first_name', 'middle_name', 'last_name'], ['student_no']);
        $students = $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')->limit(20)->get();
        $owed = StudentCharge::query()->whereIn('student_id', $students->pluck('id')->all())->whereNull('cancelled_at')
            ->selectRaw('student_id, sum(cast(amount as signed) - discount - paid) as owed')->groupBy('student_id')->pluck('owed', 'student_id');
        $currency = $this->currency();

        return response()->json(['data' => $students->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName(),
            'number' => $s->student_no, 'status' => $s->status, 'balance' => Money::toDecimal((int) ($owed->get($s->id) ?? 0), $currency)])->values()->all()]);
    }

    public function account(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->scope->canSee($user, $student) || abort(404);
        $currency = $this->currency();
        $charges = StudentCharge::query()->with('feeType')->where('student_id', $student->id)
            ->orderBy('due_on')->orderBy('id')->get();
        $years = AcademicYear::query()->whereIn('id', $charges->pluck('academic_year_id')->unique()->all())->pluck('name', 'id');
        $school = School::query()->findOrFail($this->context->idOrFail());
        $today = now($school->timezone)->toDateString();
        $open = $charges->whereNull('cancelled_at');
        $money = fn (int $minor): string => Money::toDecimal($minor, $currency);

        return response()->json([
            'currency' => $currency,
            'today' => $today,
            'student' => ['id' => $student->ulid, 'name' => $student->fullName(), 'number' => $student->student_no, 'status' => $student->status],
            'totals' => [
                'charged' => $money((int) $open->sum('amount')),
                'discount' => $money((int) $open->sum('discount')),
                'paid' => $money((int) $open->sum('paid')),
                'balance' => $money((int) $open->sum(fn (StudentCharge $c): int => $c->balance())),
                'overdue' => $money((int) $open->filter(fn (StudentCharge $c): bool => $c->due_on->toDateString() < $today)
                    ->sum(fn (StudentCharge $c): int => $c->balance())),
            ],
            'discounts' => Discount::query()->where('student_id', $student->id)->orderByDesc('id')->get()
                ->map(fn (Discount $d): array => app(DiscountController::class)->present($d))->values()->all(),
            // Results held because fees are overdue (fee lock, D97).
            'locked' => $this->feeLock->isLocked($school, $student->id),
            'credit' => ['balance' => $money($this->credits->balance($student->id)), 'reserved' => $money($this->credits->reserved($student->id))],
            'refunds' => Refund::query()->where('student_id', $student->id)->orderByDesc('id')->get()
                ->map(fn (Refund $r): array => app(CreditController::class)->presentRefund($r))->values()->all(),
            'payments' => Payment::query()->where('student_id', $student->id)->orderByDesc('paid_on')->orderByDesc('id')->get()
                ->map(fn (Payment $p): array => ['id' => $p->ulid, 'receipt_no' => $p->receipt_no, 'amount' => $money($p->amount), 'method' => $p->method,
                    'reference' => $p->reference, 'paid_on' => $p->paid_on->toDateString(),
                    'advance' => $money($p->advance), 'advance_status' => $p->advance_status,
                    'voided' => $p->voided_at === null ? null : ['at' => $p->voided_at->toIso8601String(), 'reason' => $p->void_reason]])->values()->all(),
            'charges' => $charges->map(fn (StudentCharge $c): array => [
                'id' => $c->ulid, 'year' => $years->get($c->academic_year_id), 'type' => $c->feeType->name ?? '', 'description' => $c->description,
                'amount' => $money($c->amount), 'discount' => $money($c->discount), 'paid' => $money($c->paid), 'balance' => $money($c->balance()),
                'due_on' => $c->due_on->toDateString(), 'moved' => ! $c->due_on->equalTo($c->original_due_on),
                'overdue' => $c->cancelled_at === null && $c->balance() > 0 && $c->due_on->toDateString() < $today,
                'cancelled' => $c->cancelled_at === null ? null : ['at' => $c->cancelled_at->toIso8601String(), 'reason' => $c->cancel_reason],
                'by_hand' => $c->fee_instalment_id === null && $c->late_for_charge_id === null,
                'late_fee' => $c->late_for_charge_id !== null,
            ])->values()->all(),
        ]);
    }

    public function addCharge(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->scope->canSee($user, $student) || abort(404);
        $data = $request->validate(['year' => ['required', 'string'], 'type' => ['required', 'string'], 'description' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'string', 'max:20'], 'due_on' => ['required', 'date_format:Y-m-d']]);
        $year = AcademicYear::query()->where('ulid', $data['year'])->first() ?? throw ValidationException::withMessages(['year' => __('Unknown school year.')]);
        $type = FeeType::query()->where('ulid', $data['type'])->first() ?? throw ValidationException::withMessages(['type' => __('Unknown fee type.')]);
        $amount = Money::parse((string) $data['amount'], $this->currency()) ?? throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        $this->charges->add($student, $year, $type, trim((string) $data['description']), $amount, (string) $data['due_on'], $this->access->membership($user)?->id);

        return $this->account($request, $student);
    }

    public function moveCharge(Request $request, StudentCharge $charge): JsonResponse
    {
        $student = $this->visibleStudent($request, $charge);
        $data = $request->validate(['due_on' => ['required', 'date_format:Y-m-d']]);
        $this->charges->move($charge, (string) $data['due_on']);

        return $this->account($request, $student);
    }

    public function cancelCharge(Request $request, StudentCharge $charge): JsonResponse
    {
        $student = $this->visibleStudent($request, $charge);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->charges->cancel($charge, trim((string) $data['reason']), $this->access->membership($this->currentUser($request))?->id);

        return $this->account($request, $student);
    }

    private function visibleStudent(Request $request, StudentCharge $charge): Student
    {
        $student = Student::query()->withTrashed()->find($charge->student_id);
        $student !== null && $this->scope->canSee($this->currentUser($request), $student) || abort(404);

        return $student;
    }

    /**
     * @return array{name: string, code: string, sort: int}
     */
    private function validType(Request $request, ?FeeType $type): array
    {
        // Codes are kept in capitals, so "tui" and "TUI" are the same code.
        $request->merge(['code' => strtoupper(trim($request->string('code')->toString()))]);
        $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('fee_types', 'code')->where('school_id', $this->context->idOrFail())->whereNull('deleted_at')->ignore($type?->id)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        return ['name' => trim($request->string('name')->toString()), 'code' => strtoupper($request->string('code')->toString()),
            'sort' => $request->integer('sort')];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentType(FeeType $t): array
    {
        return ['id' => $t->ulid, 'name' => $t->name, 'code' => $t->code, 'sort' => $t->sort];
    }

    private function currency(): string
    {
        return School::query()->findOrFail($this->context->idOrFail())->currency;
    }
}
