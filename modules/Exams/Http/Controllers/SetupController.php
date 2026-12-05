<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\Term;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Grading;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamType;
use Modules\Exams\Models\GradeBand;
use Modules\Exams\Models\GradingScale;
use Modules\Exams\Models\GradingScaleClass;
use Modules\Students\StudentScope;

/**
 * Exams setup: grading scales and which class uses which, exam types, term weights for
 * the year result, and the pass rules (D79–D82).
 */
final class SetupController extends Controller
{
    public function __construct(
        private readonly Grading $grading,
        private readonly ExamPlanner $planner,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
        private readonly Access $access,
        private readonly StudentScope $scope,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $sections = Section::query()->with('schoolClass')->get()
            ->filter(fn (Section $s): bool => $this->access->can($user, 'exams.manage', $s->branch_id) || $this->scope->seesAll($user)
                || in_array($s->id, $this->scope->sectionIds($user), true))
            ->sortBy(fn (Section $s): string => sprintf('%05d %s %s', $s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name))->values();
        $scales = $this->grading->scales();
        $classes = SchoolClass::query()->orderBy('sort')->orderBy('name')->orderBy('id')->get();
        $classScales = $this->grading->scalesFor($classes);
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $terms = Term::query()->whereIn('academic_year_id', $years->pluck('id'))->orderBy('starts_on')->orderBy('id')->get()->groupBy('academic_year_id');

        return response()->json([
            'scales' => $scales->map(fn (GradingScale $s): array => self::scale($s))->values()->all(),
            'classes' => $classes->map(fn (SchoolClass $c): array => [
                'id' => $c->ulid, 'name' => $c->name, 'level' => $c->level, 'scale' => $classScales[$c->id]->ulid,
            ])->values()->all(),
            'types' => ExamType::query()->orderBy('sort')->orderBy('name')->get()->map(fn (ExamType $t): array => self::type($t))->values()->all(),
            'years' => $years->map(function (AcademicYear $y) use ($terms): array {
                $weights = $this->planner->termWeights($y);

                return [
                    'id' => $y->ulid, 'name' => $y->name, 'is_current' => $y->is_current, 'archived' => $y->archived_at !== null,
                    'terms' => $terms->get($y->id, collect())->map(fn (Term $t): array => [
                        'id' => $t->ulid, 'name' => $t->name, 'starts_on' => $t->starts_on->toDateString(), 'ends_on' => $t->ends_on->toDateString(),
                        'weight' => ($weights[$t->id] ?? 0) / 100,
                    ])->values()->all(),
                ];
            })->values()->all(),
            'settings' => $this->currentSettings(),
            // The sections whose results this person may see.
            'sections' => $sections->map(fn (Section $s): array => ['id' => $s->ulid, 'label' => $s->label(), 'class' => $s->schoolClass?->ulid])->all(),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pass_mark' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'max_failed_subjects' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:30'],
            'show_rank' => ['sometimes', 'boolean'],
            'parents_see_rank' => ['sometimes', 'boolean'],
            'report_template' => ['sometimes', 'string', Rule::in(ReportCardController::TEMPLATES)],
            'paper' => ['sometimes', 'string', Rule::in(['A4', 'Letter'])],
            'must_pass' => ['sometimes', 'array', 'max:30'],
            'must_pass.*' => ['string', 'distinct', Rule::exists('subjects', 'ulid')->where('school_id', $this->schoolId())->whereNull('deleted_at')],
        ]);
        $values = [];

        foreach ($data as $key => $value) {
            $values["exams.$key"] = match ($key) {
                'pass_mark' => round((float) $value, 2),
                'must_pass' => array_values($value),
                default => $value,
            };
        }

        $this->settings->update($values);

        return response()->json($this->currentSettings());
    }

    public function termWeights(Request $request, AcademicYear $year): JsonResponse
    {
        $data = $request->validate([
            'weights' => ['present', 'nullable', 'array', 'max:12'],
            'weights.*.term' => ['required', 'string'],
            'weights.*.weight' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);
        $weights = null;

        if (is_array($data['weights'])) {
            $terms = Term::query()->where('academic_year_id', $year->id)->pluck('id', 'ulid');
            $weights = [];

            foreach ($data['weights'] as $row) {
                $id = $terms->get((string) $row['term']) ?? throw ValidationException::withMessages(['weights' => __('This term is not in the year.')]);
                $weights[(int) $id] = (int) round((float) $row['weight'] * 100);
            }
        }

        $this->planner->setTermWeights($year, $weights);

        return $this->show($request);
    }

    public function classScale(Request $request): JsonResponse
    {
        $data = $request->validate(['class' => ['required', 'string'], 'scale' => ['present', 'nullable', 'string']]);
        $class = SchoolClass::query()->where('ulid', $data['class'])->firstOrFail();
        $scale = $data['scale'] === null ? null : GradingScale::query()->where('ulid', $data['scale'])->firstOrFail();

        GradingScaleClass::query()->where('class_id', $class->id)->delete();

        if ($scale !== null) {
            GradingScaleClass::query()->create(['class_id' => $class->id, 'grading_scale_id' => $scale->id]);
        }

        return $this->show($request);
    }

    public function storeScale(Request $request): JsonResponse
    {
        $data = $request->validate($this->scaleRules() + [
            'name' => ['required', 'string', 'max:60', Rule::unique('grading_scales', 'name')->where('school_id', $this->schoolId())],
            'kind' => ['required', Rule::in(GradingScale::KINDS)],
        ]);
        $this->grading->checkBands((string) $data['kind'], $data['bands']);
        $scale = DB::transaction(function () use ($data): GradingScale {
            $scale = GradingScale::query()->create(['name' => trim((string) $data['name']), 'kind' => $data['kind']]);
            $this->grading->saveBands($scale, $data['bands']);

            return $scale;
        });

        return response()->json(self::scale($scale->load('bands')), 201);
    }

    public function updateScale(Request $request, GradingScale $scale): JsonResponse
    {
        $data = $request->validate($this->scaleRules() + [
            'name' => ['sometimes', 'string', 'max:60', Rule::unique('grading_scales', 'name')->where('school_id', $this->schoolId())->ignore($scale->id)],
        ]);

        if (isset($data['name'])) {
            $scale->update(['name' => trim((string) $data['name'])]);
        }

        $this->grading->saveBands($scale, $data['bands']);

        return response()->json(self::scale($scale->load('bands')));
    }

    public function destroyScale(GradingScale $scale): JsonResponse
    {
        if ($scale->isBuiltIn()) {
            throw ValidationException::withMessages(['scale' => __('Built-in scales cannot be deleted.')]);
        }

        // Classes that used it go back to the default for their level.
        $scale->delete();

        return response()->json(['ok' => true]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate($this->typeRules(null));
        $type = ExamType::query()->create(['name' => trim((string) $data['name']), 'code' => mb_strtoupper(trim((string) $data['code'])),
            'sort' => (int) (ExamType::query()->max('sort') ?? 0) + 10]);

        return response()->json(self::type($type), 201);
    }

    public function updateType(Request $request, ExamType $type): JsonResponse
    {
        $data = $request->validate($this->typeRules($type));
        $type->update(['name' => trim((string) $data['name']), 'code' => mb_strtoupper(trim((string) $data['code']))]);

        return response()->json(self::type($type));
    }

    public function destroyType(ExamType $type): JsonResponse
    {
        if (Exam::query()->withTrashed()->where('exam_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['type' => __('Exams use this type. It cannot be deleted.')]);
        }

        $type->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function scale(GradingScale $scale): array
    {
        return [
            'id' => $scale->ulid, 'name' => $scale->name, 'kind' => $scale->kind, 'built_in' => $scale->isBuiltIn(),
            'bands' => $scale->bands->map(fn (GradeBand $b): array => [
                'label' => $b->label, 'remark' => $b->remark,
                'min_percent' => $b->min_percent === null ? null : (float) $b->min_percent,
                'points' => $b->points === null ? null : (float) $b->points,
                'is_pass' => $b->is_pass,
            ])->values()->all(),
        ];
    }

    /**
     * @return array{id: string, name: string, code: string}
     */
    public static function type(ExamType $type): array
    {
        return ['id' => $type->ulid, 'name' => $type->name, 'code' => $type->code];
    }

    /**
     * @return array<string, mixed>
     */
    private function scaleRules(): array
    {
        return [
            'bands' => ['required', 'array', 'min:2', 'max:'.Grading::MAX_BANDS],
            'bands.*.label' => ['required', 'string', 'max:20'],
            'bands.*.remark' => ['nullable', 'string', 'max:80'],
            'bands.*.min_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'bands.*.points' => ['nullable', 'numeric', 'min:0', 'max:999', 'decimal:0,2'],
            'bands.*.is_pass' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function typeRules(?ExamType $type): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('exam_types', 'name')->where('school_id', $this->schoolId())->ignore($type?->id)],
            'code' => ['required', 'string', 'max:10'],
        ];
    }

    /**
     * @return array{pass_mark: float, max_failed_subjects: int|null, show_rank: bool, parents_see_rank: bool, report_template: string, paper: string}
     */
    private function currentSettings(): array
    {
        $max = $this->settings->get('exams.max_failed_subjects');
        $must = $this->settings->get('exams.must_pass');
        // Only subjects that still exist (a deleted subject simply stops counting).
        $mustPass = is_array($must) ? Subject::query()->whereIn('ulid', $must)->orderBy('name')->pluck('ulid')->all() : [];

        return [
            'pass_mark' => (float) $this->settings->get('exams.pass_mark'),
            'max_failed_subjects' => is_numeric($max) ? (int) $max : null,
            'show_rank' => $this->settings->bool('exams.show_rank'),
            // Parents see the position only when the school allows it (D137).
            'parents_see_rank' => $this->settings->bool('exams.parents_see_rank'),
            'report_template' => (string) $this->settings->get('exams.report_template'),
            'paper' => (string) $this->settings->get('exams.paper'),
            'must_pass' => $mustPass,
        ];
    }

    private function schoolId(): int
    {
        return $this->context->idOrFail();
    }
}
