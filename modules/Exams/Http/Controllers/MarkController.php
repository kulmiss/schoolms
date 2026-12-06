<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Exams\Grading;
use Modules\Exams\MarkBook;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\GradeBand;
use Modules\Exams\Models\Mark;
use Modules\Exams\Results;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Mark sheets (one subject of one exam for one section) and the results worked out from them.
 */
final class MarkController extends Controller
{
    public function __construct(
        private readonly MarkBook $book,
        private readonly Results $results,
        private readonly Grading $grading,
        private readonly Access $access,
        private readonly StudentScope $scope,
    ) {}

    /** The sheets of an exam that this person enters (all of them for the exams office). */
    public function sheets(Request $request, Exam $exam): JsonResponse
    {
        $rows = $this->book->sheetsFor($this->currentUser($request), $exam);

        return response()->json([
            'exam' => ['id' => $exam->ulid, 'name' => $exam->name, 'status' => $exam->status],
            'data' => array_map(fn (array $r): array => [
                'id' => $r['sheet']->ulid,
                'subject' => ['name' => $r['sheet']->subject?->name, 'code' => $r['sheet']->subject?->code],
                'section' => ['id' => $r['section']->ulid, 'label' => $r['section']->label()],
                'entered' => $r['entered'],
                'students' => $r['students'],
            ], $rows),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        [$exam, $subject, $section] = $this->target($request);

        return response()->json($this->present($this->currentUser($request), $exam, $subject, $section));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        [$exam, $subject, $section] = $this->target($request);
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            'base_version' => ['nullable', 'integer', 'min:0'],
            'marks' => ['present', 'array', 'max:300'],
            'marks.*.student' => ['required', 'string', 'distinct'],
            'marks.*.state' => ['present', 'nullable', Rule::in(Mark::STATES)],
            'marks.*.score' => ['nullable', 'numeric'],
            'marks.*.word' => ['nullable', 'string', 'max:20'],
        ]);
        $marks = [];

        foreach ((array) $data['marks'] as $mark) {
            $marks[(string) $mark['student']] = ['state' => $mark['state'], 'score' => $mark['score'] ?? null, 'word' => $mark['word'] ?? null];
        }

        $this->book->save($user, $exam, $subject, $section, $marks, isset($data['client_id']) ? (string) $data['client_id'] : null,
            isset($data['base_version']) ? (int) $data['base_version'] : null);

        return response()->json($this->present($user, $exam, $subject, $section));
    }

    /** Results of a section: one exam, or the whole term. */
    public function results(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', 'string'],
            'term' => ['required_without:exam', 'nullable', 'string'],
            'exam' => ['required_without:term', 'nullable', 'string'],
        ]);
        $user = $this->currentUser($request);
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->firstOrFail();

        if (! $this->access->can($user, 'exams.manage', $section->branch_id) && ! $this->scope->seesAll($user)
            && ! in_array($section->id, $this->scope->sectionIds($user), true)) {
            abort(404);
        }

        $report = isset($data['exam'])
            ? $this->results->exam(Exam::query()->with('term')->where('ulid', $data['exam'])->firstOrFail(), $section)
            : $this->results->term(Term::query()->where('ulid', (string) $data['term'])->firstOrFail(), $section);

        return response()->json(['section' => ['id' => $section->ulid, 'label' => $section->label()]] + $report);
    }

    /**
     * @return array{0: Exam, 1: ExamSubject, 2: Section}
     */
    private function target(Request $request): array
    {
        $data = $request->validate(['sheet' => ['required', 'string'], 'section' => ['required', 'string']]);
        $subject = ExamSubject::query()->with('subject')->where('ulid', $data['sheet'])->firstOrFail();
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->firstOrFail();
        $exam = Exam::query()->with('term')->findOrFail($subject->exam_id);

        if ($section->class_id !== $subject->class_id || ! $this->book->canSee($this->currentUser($request), $section, $subject->subject_id)) {
            abort(404);
        }

        return [$exam, $subject, $section];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user, Exam $exam, ExamSubject $subject, Section $section): array
    {
        $class = $section->schoolClass ?? abort(404);
        $scale = $this->grading->scaleFor($class);
        $sheet = $this->book->sheet($subject, $section);
        $marks = $sheet === null ? collect() : Mark::query()->where('mark_sheet_id', $sheet->id)->get()->keyBy('student_id');
        $locked = $this->book->lockedReason($user, $exam, $section, $subject->subject_id);

        return [
            'exam' => ['id' => $exam->ulid, 'name' => $exam->name, 'status' => $exam->status],
            'sheet' => $subject->ulid,
            'subject' => ['name' => $subject->subject?->name, 'code' => $subject->subject?->code],
            'section' => ['id' => $section->ulid, 'label' => $section->label()],
            'max_marks' => $subject->max_marks,
            'scale' => [
                'kind' => $scale->kind,
                'bands' => $scale->bands->map(fn (GradeBand $b): array => [
                    'label' => $b->label, 'min_percent' => $b->min_percent === null ? null : (float) $b->min_percent, 'is_pass' => $b->is_pass,
                ])->values()->all(),
            ],
            'version' => $sheet->version ?? 0,
            'changed_at' => $sheet?->updated_at->toIso8601String(),
            'locked' => $locked,
            'locked_message' => $locked === null ? null : MarkBook::lockedMessage($locked),
            'students' => $this->book->students($exam, $subject, $section)->map(function (Student $s) use ($marks): array {
                $mark = $marks->get($s->id);

                return [
                    'id' => $s->ulid,
                    'name' => $s->fullName(),
                    'number' => $s->student_no,
                    'mark' => $mark === null ? null : [
                        'state' => $mark->state,
                        'score' => $mark->score === null ? null : (float) $mark->score,
                        'word' => $mark->word,
                    ],
                ];
            })->values()->all(),
        ];
    }
}
