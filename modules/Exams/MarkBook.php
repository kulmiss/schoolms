<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\GradingScale;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\MarkSheet;
use Modules\Exams\Models\MarkSheetSave;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Entering marks: one subject of one exam for one section at a time (a mark sheet).
 * Teachers enter the subjects they teach while the exam is open; the exams office
 * (exams.manage) enters any subject, also after the exam is closed. Published results
 * are locked (step 3). Q27: "absent" counts as 0, "excused" is left out, empty = not yet.
 */
final class MarkBook
{
    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly Grading $grading,
    ) {}

    /** Why marks cannot be changed now (null = they can). */
    public function lockedReason(User $user, Exam $exam, Section $section, int $subjectId): ?string
    {
        if (AcademicYear::query()->whereKey($exam->academic_year_id)->whereNotNull('archived_at')->exists()) {
            return 'archived';
        }

        $manage = $this->access->can($user, 'exams.manage', $section->branch_id);

        return match (true) {
            $exam->status === 'published' => 'published',
            $exam->status === 'draft' => 'draft',
            $exam->status === 'closed' && ! $manage => 'closed',
            $manage => null,
            $this->teaches($user, $section, $subjectId) => null,
            default => 'not_yours',
        };
    }

    /** May the person see this sheet (enter it, or look at it)? */
    public function canSee(User $user, Section $section, int $subjectId): bool
    {
        return $this->access->can($user, 'exams.manage', $section->branch_id)
            || $this->access->can($user, 'exams.enter', $section->branch_id) && $this->teaches($user, $section, $subjectId);
    }

    /** A teacher of this subject in this section (or of the whole section). */
    public function teaches(User $user, Section $section, int $subjectId): bool
    {
        $membership = $this->access->membership($user);

        return $membership !== null && $this->access->can($user, 'exams.enter', $section->branch_id)
            && TeacherAssignment::query()->where('membership_id', $membership->id)->where('section_id', $section->id)
                ->where(fn ($q) => $q->whereNull('subject_id')->orWhere('subject_id', $subjectId))->exists();
    }

    /**
     * The sheets a person can see for an exam: each subject of each section of its classes.
     *
     * @return list<array{sheet: ExamSubject, section: Section, entered: int, students: int}>
     */
    public function sheetsFor(User $user, Exam $exam): array
    {
        $subjects = ExamSubject::query()->with('subject')->where('exam_id', $exam->id)->get();
        $sections = Section::query()->with('schoolClass')->whereIn('class_id', $subjects->pluck('class_id')->unique())->orderBy('name')->get();
        $membership = $this->access->membership($user);
        $assigned = $membership === null ? collect() : TeacherAssignment::query()->where('membership_id', $membership->id)->get();
        $entered = Mark::query()->join('mark_sheets', 'mark_sheets.id', '=', 'marks.mark_sheet_id')
            ->whereIn('marks.exam_subject_id', $subjects->pluck('id'))
            ->selectRaw('marks.exam_subject_id, mark_sheets.section_id, count(*) as n')
            ->groupBy('marks.exam_subject_id', 'mark_sheets.section_id')->toBase()->get()
            ->mapWithKeys(fn (object $r): array => [$r->exam_subject_id.':'.$r->section_id => (int) $r->n]);
        $term = $exam->term ?? Term::query()->findOrFail($exam->term_id);
        [$from, $to] = $this->window($exam, $term);
        $roll = $this->rollCall(array_values(array_map(intval(...), $sections->pluck('id')->all())), $exam->academic_year_id, $from, $to);
        [$electives, $takers] = $this->electives(array_values(array_map(intval(...), $subjects->pluck('class_id')->unique()->all())), $exam->academic_year_id);
        $rows = [];

        foreach ($sections as $section) {
            $manage = $this->access->can($user, 'exams.manage', $section->branch_id);
            $mayEnter = $this->access->can($user, 'exams.enter', $section->branch_id);

            foreach ($subjects->where('class_id', $section->class_id)->sortBy(fn (ExamSubject $s): string => (string) $s->subject?->name) as $subject) {
                $teaches = $mayEnter && $assigned->contains(fn (TeacherAssignment $a): bool => $a->section_id === $section->id
                    && ($a->subject_id === null || $a->subject_id === $subject->subject_id));

                if (! $manage && ! $teaches) {
                    continue;
                }

                $rows[] = [
                    'sheet' => $subject,
                    'section' => $section,
                    'entered' => $entered->get($subject->id.':'.$section->id, 0),
                    'students' => count($this->eligible($roll[$section->id] ?? [], $subject, $electives, $takers)),
                ];
            }
        }

        return $rows;
    }

    /**
     * The students who sit this subject in this section: on the class list during the exam
     * (or its term), and for an elective only those who take it.
     *
     * @return Collection<int, Student>
     */
    public function students(Exam $exam, ExamSubject $subject, Section $section): Collection
    {
        $term = $exam->term ?? Term::query()->findOrFail($exam->term_id);
        [$from, $to] = $this->window($exam, $term);
        [$electives, $takers] = $this->electives([$subject->class_id], $exam->academic_year_id);
        $ids = $this->eligible($this->rollCall([$section->id], $exam->academic_year_id, $from, $to)[$section->id] ?? [], $subject, $electives, $takers);

        return Student::query()->whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
    }

    public function sheet(ExamSubject $subject, Section $section): ?MarkSheet
    {
        return MarkSheet::query()->where('exam_subject_id', $subject->id)->where('section_id', $section->id)->first();
    }

    /**
     * Saves the whole sheet. A save made on an older copy is refused (409); the same save
     * sent twice (same client id) is applied once.
     *
     * @param  array<string, array{state: string|null, score?: float|int|string|null, word?: string|null}>  $marks  student id => mark
     */
    public function save(User $user, Exam $exam, ExamSubject $subject, Section $section, array $marks, ?string $clientUuid, ?int $baseVersion): MarkSheet
    {
        if ($clientUuid !== null) {
            $done = MarkSheetSave::query()->where('client_uuid', $clientUuid)->first();

            if ($done !== null) {
                $sheet = MarkSheet::query()->findOrFail($done->mark_sheet_id);

                return $sheet->exam_subject_id === $subject->id && $sheet->section_id === $section->id
                    ? $sheet : throw ValidationException::withMessages(['client_id' => __('This save was already used for another list.')]);
            }
        }

        $locked = $this->lockedReason($user, $exam, $section, $subject->subject_id);

        if ($locked !== null) {
            throw new HttpException($locked === 'published' ? 423 : 403, self::lockedMessage($locked));
        }

        $students = $this->students($exam, $subject, $section)->keyBy('ulid');

        if (array_diff(array_keys($marks), $students->keys()->all()) !== []) {
            throw ValidationException::withMessages(['marks' => __('The class list has changed. Reload the page and try again.')]);
        }

        $class = $section->schoolClass ?? throw new LogicException('A section without its class.');
        $scale = $this->grading->scaleFor($class);
        $clean = $this->check($marks, $scale, $subject);
        $membership = $this->access->membership($user);

        try {
            return DB::transaction(function () use ($subject, $section, $clean, $students, $clientUuid, $baseVersion, $membership, $exam): MarkSheet {
                $sheet = MarkSheet::query()->where('exam_subject_id', $subject->id)->where('section_id', $section->id)->lockForUpdate()->first()
                    ?? MarkSheet::query()->create(['exam_subject_id' => $subject->id, 'section_id' => $section->id, 'version' => 0]);

                if ($baseVersion !== null && $baseVersion !== $sheet->version) {
                    throw new ConflictHttpException((string) __('Someone changed these marks after you opened them. Reload the page to see them.'));
                }

                $old = Mark::query()->where('mark_sheet_id', $sheet->id)->get()->keyBy('student_id');
                $changed = 0;

                foreach ($clean as $ulid => $mark) {
                    $studentId = ($students->get($ulid) ?? throw new LogicException('Unknown student.'))->id;
                    $current = $old->get($studentId);

                    if ($mark === null) {
                        if ($current !== null) {
                            $current->delete();
                            $changed++;
                        }

                        continue;
                    }

                    if ($current === null) {
                        Mark::query()->create(['mark_sheet_id' => $sheet->id, 'exam_subject_id' => $subject->id, 'student_id' => $studentId] + $mark);
                        $changed++;
                    } elseif ($current->state !== $mark['state'] || self::score($current->score) !== $mark['score'] || $current->word !== $mark['word']) {
                        $current->update($mark);
                        $changed++;
                    }
                }

                if ($clientUuid !== null) {
                    MarkSheetSave::query()->create(['mark_sheet_id' => $sheet->id, 'client_uuid' => $clientUuid]);
                }

                if ($changed > 0) {
                    $sheet->update(['version' => $sheet->version + 1, 'updated_by' => $membership?->id]);
                    $this->activity->record('marks.saved', ['type' => 'mark_sheet', 'id' => $sheet->ulid,
                        'label' => sprintf('%s · %s · %s', $exam->name, $subject->subject?->name, $section->label())],
                        ['marks_changed' => ['new' => $changed]]);
                }

                return $sheet;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException((string) __('Someone saved these marks at the same time. Reload the page to see them.'));
        }
    }

    /** A stored score in one form ("45.50"), whatever the database returns. */
    public static function score(mixed $score): ?string
    {
        return $score === null ? null : number_format((float) $score, 2, '.', '');
    }

    public static function lockedMessage(string $reason): string
    {
        return (string) match ($reason) {
            'published' => __('Results are locked. Ask the principal.'),
            'draft' => __('Marks entry is not open yet.'),
            'closed' => __('Marks entry is closed. Ask the exams office.'),
            'archived' => __('This school year is archived. You can look, not change.'),
            default => __('You cannot enter marks for this subject.'),
        };
    }

    /**
     * Checks every mark and turns it into what is stored (null = remove).
     *
     * @param  array<string, array{state: string|null, score?: float|int|string|null, word?: string|null}>  $marks
     * @return array<string, array{state: string, score: string|null, word: string|null}|null>
     */
    private function check(array $marks, GradingScale $scale, ExamSubject $subject): array
    {
        $words = $scale->bands->pluck('label')->all();
        $clean = [];

        foreach ($marks as $ulid => $mark) {
            $state = $mark['state'];

            if ($state === null) {
                $clean[$ulid] = null;

                continue;
            }

            if (! in_array($state, Mark::STATES, true)) {
                throw ValidationException::withMessages(['marks' => __('Unknown mark.')]);
            }

            if ($state !== 'scored') {
                $clean[$ulid] = ['state' => $state, 'score' => null, 'word' => null];

                continue;
            }

            if ($scale->usesWords()) {
                $word = $mark['word'] ?? null;

                if (! is_string($word) || ! in_array($word, $words, true)) {
                    throw ValidationException::withMessages(['marks' => __('Choose a grade from the list.')]);
                }

                $clean[$ulid] = ['state' => 'scored', 'score' => null, 'word' => $word];

                continue;
            }

            $score = $mark['score'] ?? null;

            if (! is_numeric($score) || (float) $score < 0 || (float) $score > $subject->max_marks
                || round((float) $score, 2) !== (float) $score) {
                throw ValidationException::withMessages(['marks' => __('Marks must be from 0 to :max, with at most 2 decimals.', ['max' => $subject->max_marks])]);
            }

            $clean[$ulid] = ['state' => 'scored', 'score' => number_format((float) $score, 2, '.', ''), 'word' => null];
        }

        return $clean;
    }

    /**
     * @return array{0: string, 1: string} first and last day the exam counts for
     */
    private function window(Exam $exam, Term $term): array
    {
        return [$exam->starts_on?->toDateString() ?? $term->starts_on->toDateString(), $exam->ends_on?->toDateString() ?? $term->ends_on->toDateString()];
    }

    /**
     * Student ids on each section's list at some point between two days.
     *
     * @param  list<int>  $sectionIds
     * @return array<int, list<int>> section id => student ids
     */
    private function rollCall(array $sectionIds, int $yearId, string $from, string $to): array
    {
        $rows = Enrollment::query()->whereIn('section_id', $sectionIds)->where('academic_year_id', $yearId)
            ->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->whereIn('student_id', Student::query()->select('id'))
            ->get(['section_id', 'student_id']);
        $roll = [];

        foreach ($rows as $row) {
            $roll[$row->section_id][] = (int) $row->student_id;
        }

        return array_map(fn (array $ids): array => array_values(array_unique($ids)), $roll);
    }

    /**
     * Electives of some classes, and who takes each elective subject this year (two questions).
     *
     * @param  list<int>  $classIds
     * @return array{0: array<string, true>, 1: array<int, array<int, true>>} "class:subject" => true; subject id => student ids
     */
    private function electives(array $classIds, int $yearId): array
    {
        $electives = [];
        $subjects = [];

        foreach (ClassSubject::query()->whereIn('class_id', $classIds)->where('is_elective', true)->get(['class_id', 'subject_id']) as $row) {
            $electives[$row->class_id.':'.$row->subject_id] = true;
            $subjects[$row->subject_id] = true;
        }

        $takers = [];

        if ($electives !== []) {
            foreach (StudentSubject::query()->where('academic_year_id', $yearId)->whereIn('subject_id', array_keys($subjects))->get(['subject_id', 'student_id']) as $row) {
                $takers[(int) $row->subject_id][(int) $row->student_id] = true;
            }
        }

        return [$electives, $takers];
    }

    /**
     * @param  list<int>  $studentIds
     * @param  array<string, true>  $electives
     * @param  array<int, array<int, true>>  $takers
     * @return list<int>
     */
    private function eligible(array $studentIds, ExamSubject $subject, array $electives, array $takers): array
    {
        if (! isset($electives[$subject->class_id.':'.$subject->subject_id])) {
            return $studentIds;
        }

        $who = $takers[$subject->subject_id] ?? [];

        return array_values(array_filter($studentIds, fn (int $id): bool => isset($who[$id])));
    }
}
