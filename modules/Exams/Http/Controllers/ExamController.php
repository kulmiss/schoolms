<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\Term;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Grading;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\ExamType;

/**
 * Exams of a term: list, plan, change, delete (to the recycle bin), and the subjects and
 * maximum marks of each class in an exam.
 */
final class ExamController extends Controller
{
    public function __construct(private readonly ExamPlanner $planner, private readonly Grading $grading) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['term' => ['required', 'string']]);
        $term = Term::query()->where('ulid', $data['term'])->firstOrFail();
        $exams = Exam::query()->with(['type', 'term', 'classes.schoolClass'])->withCount('subjects')->where('term_id', $term->id)
            ->orderByRaw('starts_on is null')->orderBy('starts_on')->orderBy('id')->get();

        return response()->json([
            'data' => $exams->map(fn (Exam $e): array => $this->present($e))->values()->all(),
            'weights' => array_map(fn (array $w): array => [
                'class' => ['id' => $w['class']->ulid, 'name' => $w['class']->name], 'weight' => $w['weight_bp'] / 100, 'exams' => $w['exams'],
            ], array_values(array_filter($this->planner->weights($term), fn (array $w): bool => $w['exams'] > 0))),
        ]);
    }

    public function show(Exam $exam): JsonResponse
    {
        return response()->json($this->detail($exam));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true));
        $term = Term::query()->where('ulid', $data['term'])->firstOrFail();
        $type = ExamType::query()->where('ulid', $data['type'])->firstOrFail();
        $exam = $this->planner->create($term, $type->id, [
            'name' => trim((string) $data['name']), 'weight_bp' => self::bp($data['weight']),
            'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
        ], $this->classes((array) $data['classes']));

        return response()->json($this->detail($exam), 201);
    }

    public function update(Request $request, Exam $exam): JsonResponse
    {
        $data = $request->validate($this->rules(false) + ['status' => ['sometimes', Rule::in(['draft', 'open'])]]);
        $this->editable($exam);
        $changes = [];

        foreach (['starts_on', 'ends_on', 'status'] as $key) {
            if (array_key_exists($key, $data)) {
                $changes[$key] = $data[$key];
            }
        }

        if (isset($data['name'])) {
            $changes['name'] = trim((string) $data['name']);
        }

        if (isset($data['weight'])) {
            $changes['weight_bp'] = self::bp($data['weight']);
        }

        if (isset($data['type'])) {
            $changes['exam_type_id'] = ExamType::query()->where('ulid', $data['type'])->firstOrFail()->id;
        }

        $exam = $this->planner->update($exam, $changes, isset($data['classes']) ? $this->classes((array) $data['classes']) : null);

        return response()->json($this->detail($exam));
    }

    public function destroy(Exam $exam): JsonResponse
    {
        $this->editable($exam);
        $exam->delete();

        return response()->json(['ok' => true]);
    }

    public function storeSubject(Request $request, Exam $exam): JsonResponse
    {
        $data = $request->validate(['class' => ['required', 'string'], 'subject' => ['required', 'string'], 'max_marks' => ['sometimes', 'integer', 'min:1', 'max:1000']]);
        $this->editable($exam);
        $class = SchoolClass::query()->where('ulid', $data['class'])->firstOrFail();
        $subject = Subject::query()->where('ulid', $data['subject'])->firstOrFail();

        if (! ExamClass::query()->where('exam_id', $exam->id)->where('class_id', $class->id)->exists()) {
            throw ValidationException::withMessages(['class' => __('This class does not sit this exam.')]);
        }

        if (! ClassSubject::query()->where('class_id', $class->id)->where('subject_id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject' => __('This class does not have this subject.')]);
        }

        ExamSubject::query()->firstOrCreate(['exam_id' => $exam->id, 'class_id' => $class->id, 'subject_id' => $subject->id],
            ['max_marks' => (int) ($data['max_marks'] ?? ExamPlanner::DEFAULT_MAX_MARKS)]);

        return response()->json($this->detail($exam), 201);
    }

    public function updateSubject(Request $request, Exam $exam, ExamSubject $subject): JsonResponse
    {
        $data = $request->validate(['max_marks' => ['required', 'integer', 'min:1', 'max:1000']]);
        $this->editable($exam);
        $this->own($exam, $subject)->update(['max_marks' => (int) $data['max_marks']]);

        return response()->json($this->detail($exam));
    }

    public function destroySubject(Exam $exam, ExamSubject $subject): JsonResponse
    {
        $this->editable($exam);
        $this->own($exam, $subject)->delete();

        return response()->json($this->detail($exam));
    }

    public static function bp(mixed $percent): int
    {
        return (int) round((float) $percent * 100);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(bool $creating): array
    {
        $need = $creating ? 'required' : 'sometimes';

        return [
            'term' => [$creating ? 'required' : 'prohibited', 'string'],
            'type' => [$need, 'string'],
            'name' => [$need, 'string', 'max:80'],
            'weight' => [$need, 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'classes' => [$need, 'array', 'min:1', 'max:100'],
            'classes.*' => ['string', 'distinct'],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @param  array<mixed>  $ulids
     * @return Collection<int, SchoolClass>
     */
    private function classes(array $ulids): Collection
    {
        $classes = SchoolClass::query()->whereIn('ulid', array_map('strval', $ulids))->get();

        if ($classes->count() !== count($ulids)) {
            throw ValidationException::withMessages(['classes' => __('Choose classes from the list.')]);
        }

        return $classes;
    }

    private function editable(Exam $exam): void
    {
        if ($exam->status === 'published') {
            throw ValidationException::withMessages(['exam' => __('Results of this exam are published. They cannot be changed here.')]);
        }

        if (AcademicYear::query()->whereKey($exam->academic_year_id)->whereNotNull('archived_at')->exists()) {
            throw ValidationException::withMessages(['exam' => __('This school year is archived. You can look, not change.')]);
        }
    }

    private function own(Exam $exam, ExamSubject $subject): ExamSubject
    {
        return $subject->exam_id === $exam->id ? $subject : abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Exam $exam): array
    {
        return [
            'id' => $exam->ulid,
            'name' => $exam->name,
            'type' => $exam->type === null ? null : SetupController::type($exam->type),
            'term' => ['id' => $exam->term?->ulid, 'name' => $exam->term?->name],
            'weight' => $exam->weight_bp / 100,
            'starts_on' => $exam->starts_on?->toDateString(),
            'ends_on' => $exam->ends_on?->toDateString(),
            'status' => $exam->status,
            'classes' => $exam->classes->sortBy(fn (ExamClass $c): string => sprintf('%05d %s', $c->schoolClass->sort ?? 0, $c->schoolClass->name ?? ''))
                ->map(fn (ExamClass $c): array => ['id' => $c->schoolClass?->ulid, 'name' => $c->schoolClass?->name])->values()->all(),
            'subjects_count' => $exam->relationLoaded('subjects') ? $exam->subjects->count()
                : (int) ($exam->getAttributes()['subjects_count'] ?? $exam->subjects()->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Exam $exam): array
    {
        $exam->load(['type', 'term', 'classes.schoolClass', 'subjects.subject']);
        $classes = $exam->classes->map(fn (ExamClass $c): ?SchoolClass => $c->schoolClass)->filter()->values();
        $scales = $this->grading->scalesFor($classes);
        $bySubjectClass = $exam->subjects->groupBy('class_id');

        return $this->present($exam) + [
            'groups' => $classes->sortBy(fn (SchoolClass $c): string => sprintf('%05d %s', $c->sort, $c->name))->map(fn (SchoolClass $c): array => [
                'class' => ['id' => $c->ulid, 'name' => $c->name],
                'scale' => ['id' => $scales[$c->id]->ulid, 'name' => $scales[$c->id]->name, 'kind' => $scales[$c->id]->kind],
                'subjects' => $bySubjectClass->get($c->id, collect())->sortBy(fn (ExamSubject $s): string => (string) $s->subject?->name)
                    ->map(fn (ExamSubject $s): array => [
                        'id' => $s->ulid,
                        'subject' => ['id' => $s->subject?->ulid, 'name' => $s->subject?->name, 'code' => $s->subject?->code],
                        'max_marks' => $s->max_marks,
                    ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
