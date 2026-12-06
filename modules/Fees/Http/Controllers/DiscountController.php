<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Charges;
use Modules\Fees\Discounts;
use Modules\Fees\LateFees;
use Modules\Fees\Models\Discount;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\SiblingRule;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Discounts and scholarships (owner/principal), the sibling rule (owner), late-fee rules and
 * waivers (accountant, with a reason). Percentages travel as text like "12.5".
 */
final class DiscountController extends Controller
{
    public function __construct(
        private readonly Discounts $discounts,
        private readonly LateFees $lateFees,
        private readonly Charges $charges,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    public function store(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->scope->canSee($user, $student) || abort(404);
        $data = $request->validate([
            'year' => ['required', 'string'], 'name' => ['required', 'string', 'max:80'], 'kind' => ['required', Rule::in(Discount::KINDS)],
            'value' => ['required', 'string', 'max:20'], 'types' => ['required', 'array', 'min:1', 'max:50'], 'types.*' => ['string', 'distinct'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $year = AcademicYear::query()->where('ulid', $data['year'])->first() ?? throw ValidationException::withMessages(['year' => __('Unknown school year.')]);
        $value = $data['kind'] === 'percent' ? $this->percent((string) $data['value'], 'value') : $this->money((string) $data['value'], 'value');
        $discount = $this->discounts->give($student, $year, trim((string) $data['name']), (string) $data['kind'], $value,
            $this->typeIds((array) $data['types']), trim((string) $data['reason']), $this->access->membership($user)?->id);

        return response()->json($this->present($discount), 201);
    }

    public function end(Request $request, Discount $discount): JsonResponse
    {
        $user = $this->currentUser($request);
        $student = Student::query()->withTrashed()->find($discount->student_id);
        $student !== null && $this->scope->canSee($user, $student) || abort(404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->discounts->end($discount, trim((string) $data['reason']), $this->access->membership($user)?->id);

        return response()->json($this->present($discount->refresh()));
    }

    public function rules(): JsonResponse
    {
        return response()->json($this->presentRules());
    }

    /** The sibling rule: the owner sets it once; it then applies by itself (D93). */
    public function siblingRule(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->access->isOwner($user) || abort(403, __('Only the owner sets the sibling discount.'));
        $data = $request->validate(['second' => ['required', 'string', 'max:6'], 'third' => ['required', 'string', 'max:6'],
            'fourth' => ['required', 'string', 'max:6'], 'types' => ['present', 'array', 'max:50'], 'types.*' => ['string', 'distinct']]);
        $this->discounts->setSiblingRule($this->percent((string) $data['second'], 'second', true), $this->percent((string) $data['third'], 'third', true),
            $this->percent((string) $data['fourth'], 'fourth', true), $this->typeIds((array) $data['types']), $this->access->membership($user)?->id);

        return response()->json($this->presentRules());
    }

    public function lateFeeRule(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(LateFees::KINDS)], 'value' => ['nullable', 'string', 'max:20'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:365']]);
        $value = match ($data['kind']) {
            'fixed' => $this->money((string) ($data['value'] ?? ''), 'value'),
            'percent' => $this->percent((string) ($data['value'] ?? ''), 'value'),
            default => 0,
        };
        $this->settings->update(['fees.late_fee_kind' => $data['kind'], 'fees.late_fee_value' => $value, 'fees.late_fee_grace_days' => (int) $data['grace_days']]);

        return response()->json($this->presentRules());
    }

    /** Adds the late fees due today at once (they are also added every hour by themselves). */
    public function applyLateFees(): JsonResponse
    {
        return response()->json(['added' => $this->lateFees->apply($this->school())]);
    }

    public function waive(Request $request, StudentCharge $charge): JsonResponse
    {
        $user = $this->currentUser($request);
        $student = Student::query()->withTrashed()->find($charge->student_id);
        $student !== null && $this->scope->canSee($user, $student) || abort(404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->lateFees->waive($charge, trim((string) $data['reason']), $this->access->membership($user)?->id, $this->charges);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Discount $discount): array
    {
        $types = FeeType::query()->withTrashed()->whereIn('id', $discount->fee_type_ids)->orderBy('sort')->orderBy('name')->get();

        return [
            'id' => $discount->ulid, 'name' => $discount->name, 'kind' => $discount->kind,
            'value' => $discount->kind === 'percent' ? self::showPercent($discount->value) : Money::toDecimal($discount->value, $this->school()->currency),
            'types' => $types->map(fn (FeeType $t): array => ['id' => $t->ulid, 'name' => $t->name])->values()->all(),
            'year' => AcademicYear::query()->find($discount->academic_year_id)?->name, 'reason' => $discount->reason,
            'ended' => $discount->ended_at === null ? null : ['at' => $discount->ended_at->toIso8601String(), 'reason' => $discount->end_reason],
        ];
    }

    public static function showPercent(int $bp): string
    {
        return rtrim(rtrim(sprintf('%d.%02d', intdiv($bp, 100), $bp % 100), '0'), '.');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRules(): array
    {
        $rule = SiblingRule::query()->first();
        $typeIds = FeeType::query()->withTrashed()->pluck('ulid', 'id');
        $kind = (string) $this->settings->get('fees.late_fee_kind');
        $value = (int) $this->settings->get('fees.late_fee_value');

        return [
            'sibling' => [
                'second' => self::showPercent($rule->second_bp ?? 0), 'third' => self::showPercent($rule->third_bp ?? 0),
                'fourth' => self::showPercent($rule->fourth_bp ?? 0),
                'types' => array_values(array_filter(array_map(fn (int $id): ?string => $typeIds->get($id), $rule->fee_type_ids ?? []))),
            ],
            'late_fee' => [
                'kind' => $kind,
                'value' => match ($kind) {
                    'fixed' => Money::toDecimal($value, $this->school()->currency),
                    'percent' => self::showPercent($value),
                    default => null,
                },
                'grace_days' => (int) $this->settings->get('fees.late_fee_grace_days'),
            ],
        ];
    }

    /** "12.5" → 1250 (hundredths of a percent), from 0 (only when $zero) to 100. */
    private function percent(string $text, string $field, bool $zero = false): int
    {
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', trim($text), $m) !== 1) {
            throw ValidationException::withMessages([$field => __('Use a percentage like 12.5.')]);
        }

        $bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');

        if ($bp > 10000 || (! $zero && $bp === 0)) {
            throw ValidationException::withMessages([$field => __('Use a percentage above 0, at most 100.')]);
        }

        return $bp;
    }

    private function money(string $text, string $field): int
    {
        $value = Money::parse($text, $this->school()->currency);

        if ($value === null || $value === 0) {
            throw ValidationException::withMessages([$field => __('Enter an amount above 0.')]);
        }

        return $value;
    }

    /**
     * @param  array<int, mixed>  $ulids
     * @return list<int>
     */
    private function typeIds(array $ulids): array
    {
        $ids = array_values(FeeType::query()->whereIn('ulid', array_map(fn (mixed $u): string => is_string($u) ? $u : '', $ulids))->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)->all());

        if (count($ids) !== count($ulids)) {
            throw ValidationException::withMessages(['types' => __('Unknown fee type.')]);
        }

        return $ids;
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
