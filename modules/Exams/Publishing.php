<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Fraud\FraudAlarm;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\MarkChangeRequest;
use Modules\Exams\Models\MarkSheet;
use Modules\Students\Models\Student;

/**
 * Publishing results and changing them afterwards.
 *
 * An exam goes draft → open (marks entry) → closed (office only) → published. Published
 * marks are locked: a change is asked for with a reason and the principal (exams.publish)
 * approves or refuses it. A change of 20 points of the maximum or more, or one that turns a
 * pass into a fail (or back), is flagged for the owner (fraud check) in the activity log.
 */
final class Publishing
{
    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly Grading $grading,
        private readonly MarkBook $book,
        private readonly ExamNotices $notices,
        private readonly FraudAlarm $alarm,
    ) {}

    /**
     * Sheets not complete yet (fewer marks than students), to show before publishing.
     *
     * @return list<array{subject: string, section: string, entered: int, students: int}>
     */
    public function missing(User $user, Exam $exam): array
    {
        $missing = [];

        foreach ($this->book->sheetsFor($user, $exam) as $row) {
            if ($row['entered'] < $row['students']) {
                $missing[] = ['subject' => (string) $row['sheet']->subject?->name, 'section' => $row['section']->label(),
                    'entered' => $row['entered'], 'students' => $row['students']];
            }
        }

        return $missing;
    }

    public function publish(User $user, Exam $exam): Exam
    {
        if ($exam->status !== 'closed') {
            throw ValidationException::withMessages(['exam' => __('Close marks entry first, then publish.')]);
        }

        $exam->update(['status' => 'published', 'published_at' => now(), 'published_by' => $this->access->membership($user)?->id]);
        // Parents hear; telling them must never stop publishing.
        rescue(fn (): int => $this->notices->results($exam));

        return $exam;
    }

    /**
     * Asks for a change to a published mark (by its teacher or the exams office).
     *
     * @param  array{state: string|null, score?: float|int|string|null, word?: string|null}  $wanted
     */
    public function ask(User $user, Exam $exam, ExamSubject $subject, Section $section, Student $student, array $wanted, string $reason): MarkChangeRequest
    {
        if ($exam->status !== 'published') {
            throw ValidationException::withMessages(['exam' => __('These results are not published. Change the marks in the mark sheet.')]);
        }

        $this->notArchived($exam);

        if (! $this->book->students($exam, $subject, $section)->contains('id', $student->id)) {
            throw ValidationException::withMessages(['student' => __('This student does not sit this subject.')]);
        }

        $scale = $this->grading->scaleFor($section->schoolClass ?? throw new LogicException('A section without its class.'));
        $new = $this->book->check([$student->ulid => $wanted], $scale, $subject)[$student->ulid];
        $old = Mark::query()->where('exam_subject_id', $subject->id)->where('student_id', $student->id)->first();

        if (self::same($old, $new)) {
            throw ValidationException::withMessages(['score' => __('This is the mark already saved.')]);
        }

        if (MarkChangeRequest::query()->where('exam_subject_id', $subject->id)->where('student_id', $student->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['student' => __('A change for this mark is already waiting for the principal.')]);
        }

        return MarkChangeRequest::query()->create([
            'exam_subject_id' => $subject->id, 'section_id' => $section->id, 'student_id' => $student->id,
            'old_state' => $old?->state, 'old_score' => MarkBook::score($old?->score), 'old_word' => $old?->word,
            'new_state' => $new['state'] ?? null, 'new_score' => $new['score'] ?? null, 'new_word' => $new['word'] ?? null,
            'reason' => trim($reason), 'status' => 'pending',
            'is_big' => $this->alarm->isBigMarkChange(...$this->change($scale->usesWords() ? $scale->bands : null, $subject, $old?->state, MarkBook::score($old?->score), $old?->word,
                $new['state'] ?? null, $new['score'] ?? null, $new['word'] ?? null)),
            'requested_by' => $this->access->membership($user)?->id,
        ]);
    }

    /** The principal approves (the mark changes) or refuses (nothing changes). */
    public function decide(User $user, MarkChangeRequest $request, bool $approve, ?string $note): MarkChangeRequest
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['request' => __('This request was already decided.')]);
        }

        $this->notArchived(Exam::query()->withTrashed()->findOrFail((int) ExamSubject::query()->whereKey($request->exam_subject_id)->value('exam_id')));

        $membership = $this->access->membership($user);

        return DB::transaction(function () use ($user, $request, $approve, $note, $membership): MarkChangeRequest {
            $request->update(['status' => $approve ? 'approved' : 'refused', 'decided_by' => $membership?->id,
                'decided_at' => now(), 'decision_note' => $note === null || trim($note) === '' ? null : trim($note)]);
            $subject = ExamSubject::query()->with('subject')->findOrFail($request->exam_subject_id);
            $exam = Exam::query()->findOrFail($subject->exam_id);
            $student = Student::query()->withTrashed()->findOrFail($request->student_id);
            $label = sprintf('%s · %s · %s', $exam->name, $subject->subject?->name, $student->fullName());

            if (! $approve) {
                $this->activity->record('marks.change_refused', ['type' => 'mark_change', 'id' => $request->ulid, 'label' => $label]);

                return $request;
            }

            $sheet = MarkSheet::query()->where('exam_subject_id', $subject->id)->where('section_id', $request->section_id)->lockForUpdate()->first()
                ?? MarkSheet::query()->create(['exam_subject_id' => $subject->id, 'section_id' => $request->section_id, 'version' => 0]);
            $mark = Mark::query()->where('exam_subject_id', $subject->id)->where('student_id', $request->student_id)->first();

            if ($request->new_state === null) {
                $mark?->delete();
            } else {
                Mark::query()->updateOrCreate(['exam_subject_id' => $subject->id, 'student_id' => $request->student_id],
                    ['mark_sheet_id' => $sheet->id, 'state' => $request->new_state, 'score' => $request->new_score, 'word' => $request->new_word]);
            }

            $sheet->update(['version' => $sheet->version + 1, 'updated_by' => $membership?->id]);
            // Fraud check (D163): the owner hears of a big change of a published mark.
            $scale = $this->grading->scaleFor(SchoolClass::query()->findOrFail($subject->class_id));
            // Scores come back as text (MySQL) or numbers (SQLite): the same text either way.
            [$points, $passFail] = $this->change($scale->usesWords() ? $scale->bands : null, $subject, $request->old_state, MarkBook::score($request->old_score),
                $request->old_word, $request->new_state, MarkBook::score($request->new_score), $request->new_word);
            $this->alarm->markChanged($user, $label, $points, $passFail);
            $this->activity->record($request->is_big ? 'marks.big_change' : 'marks.change_approved', ['type' => 'mark_change', 'id' => $request->ulid, 'label' => $label], [
                'mark' => ['old' => self::describe($request->old_state, $request->old_score, $request->old_word),
                    'new' => self::describe($request->new_state, $request->new_score, $request->new_word)],
                'reason' => ['new' => $request->reason],
            ]);

            return $request;
        });
    }

    /**
     * Requests the person may see: the principal sees all, others their own.
     *
     * @return Collection<int, MarkChangeRequest>
     */
    public function requests(User $user, ?string $status): Collection
    {
        $membership = $this->access->membership($user);

        return MarkChangeRequest::query()->with(['examSubject.subject', 'section.schoolClass', 'student', 'requester.user', 'decider.user'])
            ->when(! $this->access->can($user, 'exams.publish'), fn ($q) => $q->where('requested_by', $membership->id ?? 0))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->limit(200)->get();
    }

    private function notArchived(Exam $exam): void
    {
        if (AcademicYear::query()->whereKey($exam->academic_year_id)->whereNotNull('archived_at')->exists()) {
            throw ValidationException::withMessages(['exam' => __('This school year is archived. You can look, not change.')]);
        }
    }

    public static function describe(?string $state, mixed $score, ?string $word): string
    {
        return match ($state) {
            null => '–',
            'absent' => (string) __('Absent'),
            'excused' => (string) __('Excused'),
            default => $word ?? (string) MarkBook::score($score),
        };
    }

    /**
     * @param  array{state: string, score: string|null, word: string|null}|null  $new
     */
    private static function same(?Mark $old, ?array $new): bool
    {
        if ($old === null || $new === null) {
            return $old === null && $new === null;
        }

        return $old->state === $new['state'] && MarkBook::score($old->score) === $new['score'] && $old->word === $new['word'];
    }

    /**
     * How much a mark changes: points (of 100) and whether pass ↔ fail flips on a words scale.
     *
     * @param  Collection<int, Models\GradeBand>|null  $words  bands of a words-only scale
     * @return array{0: float, 1: bool}
     */
    private function change(?Collection $words, ExamSubject $subject, ?string $oldState, ?string $oldScore, ?string $oldWord,
        ?string $newState, ?string $newScore, ?string $newWord): array
    {
        if ($words !== null) {
            $pass = fn (?string $word): ?bool => $word === null ? null : $words->firstWhere('label', $word)?->is_pass;

            return [0.0, $pass($oldWord) !== null && $pass($newWord) !== null && $pass($oldWord) !== $pass($newWord)];
        }

        // Absent and "no mark" count as 0 here; excused too (it can hide a mark).
        $points = fn (?string $state, ?string $score): float => $state === 'scored' && $score !== null ? (float) $score * 100 / $subject->max_marks : 0.0;

        return [abs($points($newState, $newScore) - $points($oldState, $oldScore)), false];
    }
}
