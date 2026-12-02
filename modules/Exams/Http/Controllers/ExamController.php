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
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\Term;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Grading;
use Modules\Exams\MarkBook;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\ExamType;
use Modules\Exams\Models\Mark;
use Modules\Exams\Publishing;
use Modules\Students\Models\Student;

/**
 * Exams of a term: list, plan, change, delete (to the recycle bin), and the subjects and
 * maximum marks of each class in an exam.
 */
final class ExamController extends Controller
{
    public function __construct(
        private readonly ExamPlanner $planner,
        private readonly Grading $grading,
        private readonly Publishing $publishing,
        private readonly MarkBook $book,
    ) {}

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
        $data = $request->validate($this->rules(false) + ['status' => ['sometimes', Rule::in(['draft', 'open', 'closed'])]]);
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

    /** Maximum marks, and the exam timetable: the day and time of the subject. */
    public function updateSubject(Request $request, Exam $exam, ExamSubject $subject): JsonResponse
    {
        $data = $request->validate([
            'max_marks' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'sits_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'starts_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'nullable', 'date_format:H:i'],
        ]);
        $this->editable($exam);
        $subject = $this->own($exam, $subject);
        $changes = [];

        if (isset($data['max_marks'])) {
            if ((int) $data['max_marks'] !== $subject->max_marks && Mark::query()->where('exam_subject_id', $subject->id)->exists()) {
                throw ValidationException::withMessages(['max_marks' => __('Marks are already entered out of :max. The maximum cannot change now.', ['max' => $subject->max_marks])]);
            }

            $changes['max_marks'] = (int) $data['max_marks'];
        }

        if (array_key_exists('sits_on', $data) || array_key_exists('starts_at', $data) || array_key_exists('ends_at', $data)) {
            $changes += $this->sitting($exam, $data['sits_on'] ?? null, $data['starts_at'] ?? null, $data['ends_at'] ?? null);
        }

        $subject->update($changes);

        return response()->json($this->detail($exam));
    }

    public function publish(Request $request, Exam $exam): JsonResponse
    {
        $this->publishing->publish($this->currentUser($request), $exam);

        return response()->json($this->detail($exam));
    }

    /** Sheets with marks still missing, shown before publishing. */
    public function missing(Request $request, Exam $exam): JsonResponse
    {
        return response()->json(['data' => $this->publishing->missing($this->currentUser($request), $exam)]);
    }

    /** Admit cards of a section: each student with the class's exam timetable. */
    public function admitCards(Request $request, Exam $exam): JsonResponse
    {
        $data = $request->validate(['section' => ['required', 'string']]);
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->firstOrFail();
        $subjects = ExamSubject::query()->with('subject')->where('exam_id', $exam->id)->where('class_id', $section->class_id)->get();

        if ($subjects->isEmpty()) {
            abort(404);
        }

        // Every student who sits at least one subject gets one card.
        $exam->loadMissing('term');
        $ids = $subjects->flatMap(fn (ExamSubject $s) => $this->book->students($exam, $s, $section)->pluck('id'))->unique();
        $students = Student::query()->whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();

        return response()->json([
            'exam' => ['id' => $exam->ulid, 'name' => $exam->name],
            'section' => ['id' => $section->ulid, 'label' => $section->label()],
            'timetable' => $this->sittings($subjects),
            'students' => $students->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName(), 'number' => $s->student_no])->values()->all(),
        ]);
    }

    public function destroySubject(Exam $exam, ExamSubject $subject): JsonResponse
    {
        $this->editable($exam);
        $this->own($exam, $subject)->delete();

        return response()->json($this->detail($exam));
    }

    /**
     * Checks a sitting: a day inside the exam (or its term), and both times or none.
     *
     * @return array{sits_on: string|null, starts_at: string|null, ends_at: string|null}
     */
    private function sitting(Exam $exam, ?string $day, ?string $from, ?string $to): array
    {
        if ($day === null) {
            if ($from !== null || $to !== null) {
                throw ValidationException::withMessages(['sits_on' => __('Choose the day first.')]);
            }

            return ['sits_on' => null, 'starts_at' => null, 'ends_at' => null];
        }

        $term = $exam->term ?? Term::query()->findOrFail($exam->term_id);
        $first = $exam->starts_on?->toDateString() ?? $term->starts_on->toDateString();
        $last = $exam->ends_on?->toDateString() ?? $term->ends_on->toDateString();

        if ($day < $first || $day > $last) {
            throw ValidationException::withMessages(['sits_on' => __('The day must be inside the exam days.')]);
        }

        if (($from === null) !== ($to === null)) {
            throw ValidationException::withMessages(['ends_at' => __('Give the start and the end time, or neither.')]);
        }

        if ($from !== null && $to !== null && $to <= $from) {
            throw ValidationException::withMessages(['ends_at' => __('The end time must be after the start time.')]);
        }

        return ['sits_on' => $day, 'starts_at' => $from, 'ends_at' => $to];
    }

    /**
     * A class's exam timetable, by day and time; subjects at the same time are marked.
     *
     * @param  Collection<int, ExamSubject>  $subjects
     * @return list<array{id: string, subject: string|null, code: string|null, sits_on: string|null, starts_at: string|null, ends_at: string|null, clash: bool}>
     */
    private function sittings(Collection $subjects): array
    {
        $sorted = $subjects->sortBy(fn (ExamSubject $s): string => ($s->sits_on?->toDateString() ?? '9999').($s->starts_at ?? '99:99').$s->subject?->name)->values();

        return array_values($sorted->map(fn (ExamSubject $s): array => [
            'id' => $s->ulid,
            'subject' => $s->subject?->name,
            'code' => $s->subject?->code,
            'sits_on' => $s->sits_on?->toDateString(),
            'starts_at' => $s->starts_at,
            'ends_at' => $s->ends_at,
            'clash' => $s->sits_on !== null && $s->starts_at !== null && $sorted->contains(fn (ExamSubject $o): bool => $o->id !== $s->id
                && $o->sits_on?->toDateString() === $s->sits_on->toDateString() && $o->starts_at !== null && $o->ends_at !== null
                && $o->starts_at < $s->ends_at && $s->starts_at < $o->ends_at),
        ])->all());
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
            'published_at' => $exam->published_at?->toIso8601String(),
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
                        'sits_on' => $s->sits_on?->toDateString(),
                        'starts_at' => $s->starts_at,
                        'ends_at' => $s->ends_at,
                    ])->values()->all(),
                'timetable' => $this->sittings($bySubjectClass->get($c->id, collect())),
            ])->values()->all(),
        ];
    }
}
