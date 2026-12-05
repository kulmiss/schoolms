<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\Section;
use Modules\Exams\MarkBook;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\MarkChangeRequest;
use Modules\Exams\Publishing;
use Modules\Students\Models\Student;

/**
 * Changes to published marks: asked by a teacher or the office, decided by the principal.
 */
final class ChangeRequestController extends Controller
{
    public function __construct(private readonly Publishing $publishing, private readonly MarkBook $book) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'refused'])]]);
        $rows = $this->publishing->requests($this->currentUser($request), $data['status'] ?? null);

        return response()->json(['data' => $rows->map(fn (MarkChangeRequest $r): array => $this->present($r))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sheet' => ['required', 'string'],
            'section' => ['required', 'string'],
            'student' => ['required', 'string'],
            'state' => ['present', 'nullable', Rule::in(Mark::STATES)],
            'score' => ['nullable', 'numeric'],
            'word' => ['nullable', 'string', 'max:20'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);
        $user = $this->currentUser($request);
        $subject = ExamSubject::query()->with('subject')->where('ulid', $data['sheet'])->firstOrFail();
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->firstOrFail();
        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        $exam = Exam::query()->with('term')->findOrFail($subject->exam_id);

        if ($section->class_id !== $subject->class_id || ! $this->book->canSee($user, $section, $subject->subject_id)) {
            abort(404);
        }

        $change = $this->publishing->ask($user, $exam, $subject, $section, $student,
            ['state' => $data['state'], 'score' => $data['score'] ?? null, 'word' => $data['word'] ?? null], (string) $data['reason']);

        return response()->json($this->present($change->refresh()), 201);
    }

    public function approve(Request $request, MarkChangeRequest $change): JsonResponse
    {
        return $this->decide($request, $change, true);
    }

    public function refuse(Request $request, MarkChangeRequest $change): JsonResponse
    {
        return $this->decide($request, $change, false);
    }

    private function decide(Request $request, MarkChangeRequest $change, bool $approve): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $this->publishing->decide($this->currentUser($request), $change, $approve, isset($data['note']) ? (string) $data['note'] : null);

        return response()->json($this->present($change->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MarkChangeRequest $r): array
    {
        $r->loadMissing(['examSubject.subject', 'section.schoolClass', 'student', 'requester.user', 'decider.user']);
        $exam = $r->examSubject === null ? null : Exam::query()->withTrashed()->find($r->examSubject->exam_id);

        return [
            'id' => $r->ulid,
            'exam' => $exam?->name,
            'subject' => $r->examSubject?->subject?->name,
            'section' => $r->section?->label(),
            'student' => $r->student?->fullName(),
            'old' => Publishing::describe($r->old_state, $r->old_score, $r->old_word),
            'new' => Publishing::describe($r->new_state, $r->new_score, $r->new_word),
            'max_marks' => $r->examSubject?->max_marks,
            'reason' => $r->reason,
            'status' => $r->status,
            'is_big' => $r->is_big,
            'requested_by' => $r->requester?->user?->name,
            'asked_at' => $r->created_at->toIso8601String(),
            'decided_by' => $r->decider?->user?->name,
            'decided_at' => $r->decided_at?->toIso8601String(),
            'note' => $r->decision_note,
        ];
    }
}
