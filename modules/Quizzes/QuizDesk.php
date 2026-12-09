<?php

declare(strict_types=1);

namespace Modules\Quizzes;

use App\Access\Access;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Teaching;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Quizzes\Models\QuizItem;
use Modules\Quizzes\Models\QuizQuestion;
use Modules\Quizzes\Models\QuizSection;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;

/** Quizzes: who may make them, setting them, taking them and marking (D121, D141–D144). */
final class QuizDesk
{
    public const SET_PARENT = 'quizzes.set_parent';

    public const SET_STUDENT = 'quizzes.set_student';

    /** Seconds after the time is up in which answers are still taken (slow networks). */
    public const GRACE_SECONDS = 30;

    public const MAX_QUESTIONS = 100;

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly Families $families,
        private readonly Notifier $notifier,
        private readonly CurrentSchool $context,
    ) {}

    public function manages(User $user): bool
    {
        return $this->access->can($user, 'quizzes.manage');
    }

    public function membershipOf(User $user): ?int
    {
        return $this->access->membership($user)?->id;
    }

    /** May this person set a quiz of this subject for this section? */
    public function mayTeach(User $user, Section $section, int $subjectId): bool
    {
        return $this->manages($user)
            || ($this->access->can($user, 'quizzes.create') && $this->teaching->teaches($this->membershipOf($user), $section, $subjectId));
    }

    /**
     * Sections this person may set quizzes for, each with the subjects allowed.
     *
     * @return Collection<int, array{section: Section, subjects: Collection<int, Subject>}>
     */
    public function options(User $user): Collection
    {
        $sections = $this->manages($user) ? Section::query()->with('schoolClass')->get()
            : Section::query()->with('schoolClass')->whereIn('id', $this->teaching->sectionsOf($this->membershipOf($user)))->get();
        $plan = ClassSubject::query()->with('subject')->whereIn('class_id', $sections->pluck('class_id')->unique())->get()->groupBy('class_id');

        return $sections->sortBy(fn (Section $s): string => $s->label())->values()
            ->map(fn (Section $s): array => ['section' => $s, 'subjects' => ($plan->get($s->class_id) ?? collect())
                ->map(fn (ClassSubject $cs): ?Subject => $cs->subject)->filter()
                ->filter(fn (Subject $subject): bool => $this->mayTeach($user, $s, $subject->id))->sortBy('name')->values()])
            ->filter(fn (array $o): bool => $o['subjects']->isNotEmpty())->values();
    }

    /** May this person use (see and add to) the question bank of this subject? */
    public function mayUseSubject(User $user, int $subjectId): bool
    {
        if ($this->manages($user)) {
            return true;
        }

        $membership = $this->membershipOf($user);

        return $this->access->can($user, 'quizzes.create') && Section::query()->whereIn('id', $this->teaching->sectionsOf($membership))->get()
            ->contains(fn (Section $s): bool => $this->teaching->teaches($membership, $s, $subjectId));
    }

    /** May this person change or delete this bank question? Who made it, or quizzes.manage. */
    public function mayEditQuestion(User $user, QuizQuestion $question): bool
    {
        return $this->manages($user) || ($question->created_by !== null && $question->created_by === $this->membershipOf($user));
    }

    /** May this person change, delete and see the results of this quiz? */
    public function mayManageQuiz(User $user, Quiz $quiz): bool
    {
        return $this->manages($user) || ($quiz->created_by !== null && $quiz->created_by === $this->membershipOf($user));
    }

    /** Staff who see a quiz: who made it, quizzes.manage, or who teaches one of its sections. */
    public function maySeeQuiz(User $user, Quiz $quiz): bool
    {
        return $this->mayManageQuiz($user, $quiz)
            || array_intersect($this->sectionIds($quiz), $this->teaching->sectionsOf($this->membershipOf($user))) !== [];
    }

    /**
     * Sets a quiz: checks everything, copies the questions in, tells students and parents.
     *
     * @param  array{sections: list<string>, subject: string, title: string, instructions: string|null, opens_at: string,
     *     closes_at: string, minutes: int|null, attempts: int, shuffle: bool, questions: list<string>}  $data
     */
    public function create(User $user, array $data): Quiz
    {
        $school = $this->school();
        [$subject, $sections] = $this->checkPlace($user, $data['sections'], $data['subject']);
        [$opens, $closes] = $this->checkWindow($school, $data['opens_at'], $data['closes_at'], true);
        $questions = $this->checkQuestions($user, $data['questions'], $subject->id);

        $quiz = DB::transaction(function () use ($user, $data, $subject, $sections, $opens, $closes, $questions): Quiz {
            $quiz = Quiz::query()->create(['subject_id' => $subject->id, 'title' => $data['title'], 'instructions' => $data['instructions'],
                'opens_at' => $opens, 'closes_at' => $closes, 'minutes' => $data['minutes'], 'attempts' => $data['attempts'],
                'shuffle' => $data['shuffle'], 'created_by' => $this->membershipOf($user)]);
            $this->placeIn($quiz, $sections, $questions);

            return $quiz;
        });

        $this->tell($school, $quiz, $subject);

        return $quiz;
    }

    /**
     * Before it opens (and with no attempts) everything may change; after that only the closing time.
     *
     * @param  array{sections: list<string>, subject: string, title: string, instructions: string|null, opens_at: string,
     *     closes_at: string, minutes: int|null, attempts: int, shuffle: bool, questions: list<string>}  $data
     */
    public function update(User $user, Quiz $quiz, array $data): Quiz
    {
        $school = $this->school();
        $started = $quiz->opens_at->lte(now()) || QuizAttempt::query()->where('quiz_id', $quiz->id)->exists();

        if ($started) {
            [, $closes] = $this->checkWindow($school, $quiz->opens_at->setTimezone($school->timezone)->format('Y-m-d H:i'), $data['closes_at'], false);
            $quiz->update(['closes_at' => $closes]);

            return $quiz;
        }

        [$subject, $sections] = $this->checkPlace($user, $data['sections'], $data['subject']);
        [$opens, $closes] = $this->checkWindow($school, $data['opens_at'], $data['closes_at'], true);
        $questions = $this->checkQuestions($user, $data['questions'], $subject->id);

        DB::transaction(function () use ($quiz, $data, $subject, $sections, $opens, $closes, $questions): void {
            $quiz->update(['subject_id' => $subject->id, 'title' => $data['title'], 'instructions' => $data['instructions'],
                'opens_at' => $opens, 'closes_at' => $closes, 'minutes' => $data['minutes'], 'attempts' => $data['attempts'],
                'shuffle' => $data['shuffle']]);
            QuizSection::query()->where('quiz_id', $quiz->id)->delete();
            QuizItem::query()->where('quiz_id', $quiz->id)->delete();
            $this->placeIn($quiz, $sections, $questions);
        });

        return $quiz;
    }

    /**
     * Students the quiz is for: in its sections now, and taking its subject if it is an elective.
     *
     * @return list<int>
     */
    public function studentsOf(Quiz $quiz): array
    {
        $year = Enrollments::currentYear();

        if ($year === null) {
            return [];
        }

        $sections = Section::query()->whereIn('id', $this->sectionIds($quiz))->get();
        $students = [];

        foreach ($sections as $section) {
            $inSection = Enrollment::query()->where('academic_year_id', $year->id)->where('section_id', $section->id)->whereNull('ends_on')
                ->whereIn('student_id', Student::query()->select('id'))->pluck('student_id')->map(intval(...))->all();

            if ($this->isElective($section->class_id, $quiz->subject_id)) {
                $inSection = array_intersect($inSection, StudentSubject::query()->where('academic_year_id', $year->id)
                    ->where('subject_id', $quiz->subject_id)->pluck('student_id')->map(intval(...))->all());
            }

            array_push($students, ...$inSection);
        }

        return array_values(array_unique($students));
    }

    /**
     * Quizzes for one student (their section now; electives they take), newest closing first.
     *
     * @return Collection<int, Quiz>
     */
    public function forStudent(Student $student): Collection
    {
        $year = Enrollments::currentYear();
        $section = $year === null ? null : Section::query()->whereKey(Enrollment::query()->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)->whereNull('ends_on')->value('section_id'))->first();

        if ($year === null || $section === null) {
            return collect();
        }

        $taken = StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->pluck('subject_id')->map(intval(...))->all();

        return Quiz::query()->with('subject')->whereIn('id', QuizSection::query()->where('section_id', $section->id)->select('quiz_id'))
            ->orderByDesc('closes_at')->orderByDesc('id')->get()
            ->filter(fn (Quiz $q): bool => ! $this->isElective($section->class_id, $q->subject_id) || in_array($q->subject_id, $taken, true))
            ->values();
    }

    /** Starts (or goes back to) the student's own attempt. Throws when it may not start. */
    public function start(User $user, Quiz $quiz): QuizAttempt
    {
        $studentId = $this->families->selfStudentId($user->id);
        $student = $studentId === null ? null : Student::query()->find($studentId);

        if ($student === null || ! $this->forStudent($student)->contains('id', $quiz->id)) {
            abort(404);
        }

        $now = CarbonImmutable::now();

        if ($now->lt($quiz->opens_at) || $now->gte($quiz->closes_at)) {
            throw ValidationException::withMessages(['quiz' => __('This quiz is not open now.')]);
        }

        $this->settleFor($quiz->id, $student->id);

        try {
            return DB::transaction(function () use ($quiz, $student, $now): QuizAttempt {
                $tries = QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->lockForUpdate()->get();
                $open = $tries->firstWhere('submitted_at', null);

                if ($open !== null) {
                    return $open;
                }

                if ($tries->count() >= $quiz->attempts) {
                    throw ValidationException::withMessages(['quiz' => __('You have used all your tries for this quiz.')]);
                }

                $items = QuizItem::query()->where('quiz_id', $quiz->id)->orderBy('position')->get();
                $layout = array_values($items->map(fn (QuizItem $i): array => ['item' => $i->id,
                    'choices' => $i->kind === 'choice' ? $this->maybeShuffle(array_keys($i->choices ?? []), $quiz->shuffle) : []])->all());
                $due = $quiz->minutes === null ? CarbonImmutable::parse($quiz->closes_at)
                    : CarbonImmutable::parse($quiz->closes_at)->min($now->addMinutes($quiz->minutes));

                return QuizAttempt::query()->create(['quiz_id' => $quiz->id, 'student_id' => $student->id, 'number' => $tries->count() + 1,
                    'started_at' => $now, 'due_at' => $due, 'layout' => $this->maybeShuffle($layout, $quiz->shuffle), 'answers' => [],
                    'total' => (int) $items->sum('points')]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two starts at the same moment: the other one won; use its attempt.
            return QuizAttempt::query()->where('quiz_id', $quiz->id)->where('student_id', $student->id)->whereNull('submitted_at')->firstOrFail();
        }
    }

    /** Is this the student's own attempt (the one logged in)? */
    public function isOwn(User $user, QuizAttempt $attempt): bool
    {
        return $this->families->selfStudentId($user->id) === $attempt->student_id;
    }

    /** May this person look at the attempt (the student, their parents)? */
    public function maySeeAttempt(User $user, QuizAttempt $attempt): bool
    {
        return $this->families->mayView($user, $attempt->student_id);
    }

    /** Is there still time to answer (with a short grace)? */
    public function stillOpen(QuizAttempt $attempt): bool
    {
        return $attempt->submitted_at === null && now()->lte($attempt->due_at->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * Saves some answers (item id => answer). Only items of the attempt; answers are cut to a safe size.
     *
     * @param  array<array-key, mixed>  $answers
     */
    public function save(QuizAttempt $attempt, array $answers): QuizAttempt
    {
        return DB::transaction(function () use ($attempt, $answers): QuizAttempt {
            $fresh = QuizAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if (! $this->stillOpen($fresh)) {
                throw ValidationException::withMessages(['answers' => __('The time for this quiz is over.')]);
            }

            $kinds = QuizItem::query()->whereIn('id', array_column($fresh->layout, 'item'))->pluck('kind', 'id');
            $saved = $fresh->answers;

            foreach ($answers as $item => $value) {
                $kind = $kinds[(int) $item] ?? null;

                if ($kind === null) {
                    continue;
                }

                $clean = match ($kind) {
                    'choice' => is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null,
                    'truefalse' => is_bool($value) ? $value : null,
                    default => is_string($value) || is_int($value) || is_float($value) ? mb_substr(trim((string) $value), 0, 200) : null,
                };

                if ($clean === null || $clean === '') {
                    unset($saved[(int) $item]);
                } else {
                    $saved[(int) $item] = $clean;
                }
            }

            $fresh->update(['answers' => $saved]);

            return $fresh;
        });
    }

    /** Hands the attempt in and marks it. Nothing happens to one already handed in. */
    public function submit(QuizAttempt $attempt): QuizAttempt
    {
        return DB::transaction(function () use ($attempt): QuizAttempt {
            $fresh = QuizAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($fresh->submitted_at === null) {
                $fresh->update(['submitted_at' => now()->min($fresh->due_at->copy()->addSeconds(self::GRACE_SECONDS)), 'score' => $this->mark($fresh)]);
            }

            return $fresh;
        });
    }

    /** Counts leaving the quiz tab (D144). Only while the attempt runs. */
    public function leftTab(QuizAttempt $attempt): QuizAttempt
    {
        if ($this->stillOpen($attempt)) {
            QuizAttempt::query()->whereKey($attempt->id)->whereNull('submitted_at')->increment('tab_leaves');
        }

        return $attempt->refresh();
    }

    /** Marks attempts whose time ran out without being handed in (with the answers saved so far). */
    public function settleFor(int $quizId, ?int $studentId = null): void
    {
        $late = QuizAttempt::query()->where('quiz_id', $quizId)->whereNull('submitted_at')
            ->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))
            ->where('due_at', '<', now()->subSeconds(self::GRACE_SECONDS))->pluck('id');

        foreach ($late as $id) {
            DB::transaction(function () use ($id): void {
                $attempt = QuizAttempt::query()->whereKey($id)->whereNull('submitted_at')->lockForUpdate()->first();
                $attempt?->update(['submitted_at' => $attempt->due_at, 'score' => $this->mark($attempt)]);
            });
        }
    }

    /** The score of an attempt from its saved answers. */
    public function mark(QuizAttempt $attempt): int
    {
        $score = 0;

        foreach (QuizItem::query()->whereIn('id', array_column($attempt->layout, 'item'))->get() as $item) {
            if (Marking::isRight($item->kind, $item->answer, $attempt->answers[$item->id] ?? null)) {
                $score += $item->points;
            }
        }

        return $score;
    }

    /**
     * @return list<int>
     */
    public function sectionIds(Quiz $quiz): array
    {
        return array_values(QuizSection::query()->where('quiz_id', $quiz->id)->pluck('section_id')->map(intval(...))->all());
    }

    /**
     * @param  list<string>  $sectionUlids
     * @return array{0: Subject, 1: Collection<int, Section>}
     */
    private function checkPlace(User $user, array $sectionUlids, string $subjectUlid): array
    {
        $subject = Subject::query()->where('ulid', $subjectUlid)->first()
            ?? throw ValidationException::withMessages(['subject' => __('This subject cannot be found.')]);
        $sections = Section::query()->whereIn('ulid', $sectionUlids)->get();

        if ($sections->isEmpty() || $sections->count() !== count(array_unique($sectionUlids))) {
            throw ValidationException::withMessages(['sections' => __('One of the classes cannot be found.')]);
        }

        foreach ($sections as $section) {
            $this->mayTeach($user, $section, $subject->id)
                || throw ValidationException::withMessages(['sections' => __('You may only set quizzes for what you teach.')]);
            ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subject->id)->exists()
                || throw ValidationException::withMessages(['subject' => __(':class does not have this subject.', ['class' => $section->label()])]);
        }

        return [$subject, $sections];
    }

    /**
     * School-time "Y-m-d H:i" → UTC; closes after it opens, in the future, within a year.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function checkWindow(School $school, string $opensAt, string $closesAt, bool $checkOpens): array
    {
        $read = function (string $value, string $field) use ($school): CarbonImmutable {
            $time = CarbonImmutable::createFromFormat('!Y-m-d H:i', $value, $school->timezone);

            return $time !== null && $time->format('Y-m-d H:i') === $value ? $time->utc()
                : throw ValidationException::withMessages([$field => __('Choose a day and a time.')]);
        };
        $opens = $read($opensAt, 'opens_at');
        $closes = $read($closesAt, 'closes_at');
        $now = CarbonImmutable::now();

        if ($checkOpens && ($opens->lt($now->subDay()) || $opens->gt($now->addYear()))) {
            throw ValidationException::withMessages(['opens_at' => __('The quiz must open between yesterday and one year ahead.')]);
        }

        if ($closes->lte($opens) || $closes->lte($now) || $closes->gt($opens->addDays(90))) {
            throw ValidationException::withMessages(['closes_at' => __('The quiz must close after it opens, in the future, and within 90 days.')]);
        }

        return [$opens, $closes];
    }

    /**
     * @param  list<string>  $ulids
     * @return list<QuizQuestion>
     */
    private function checkQuestions(User $user, array $ulids, int $subjectId): array
    {
        if ($ulids === [] || count($ulids) > self::MAX_QUESTIONS || count(array_unique($ulids)) !== count($ulids)) {
            throw ValidationException::withMessages(['questions' => __('Choose 1 to 100 questions.')]);
        }

        $found = QuizQuestion::query()->whereIn('ulid', $ulids)->where('subject_id', $subjectId)->get()->keyBy('ulid');

        if ($found->count() !== count($ulids) || ! $this->mayUseSubject($user, $subjectId)) {
            throw ValidationException::withMessages(['questions' => __('Some questions cannot be used for this subject.')]);
        }

        $list = [];

        foreach ($ulids as $ulid) {
            $list[] = $found->get($ulid) ?? throw ValidationException::withMessages(['questions' => __('Some questions cannot be used for this subject.')]);
        }

        return $list;
    }

    /**
     * @param  Collection<int, Section>  $sections
     * @param  list<QuizQuestion>  $questions
     */
    private function placeIn(Quiz $quiz, Collection $sections, array $questions): void
    {
        foreach ($sections as $section) {
            QuizSection::query()->create(['quiz_id' => $quiz->id, 'section_id' => $section->id]);
        }

        foreach ($questions as $i => $q) {
            QuizItem::query()->create(['quiz_id' => $quiz->id, 'position' => $i + 1, 'kind' => $q->kind, 'text' => $q->text,
                'choices' => $q->choices, 'answer' => $q->answer, 'points' => $q->points]);
        }
    }

    private function tell(School $school, Quiz $quiz, Subject $subject): void
    {
        $students = $this->studentsOf($quiz);
        $closes = CarbonImmutable::parse($quiz->closes_at)->setTimezone($school->timezone);
        $message = Message::lang('quizzes.notify.set.title', 'quizzes.notify.set.body', ['subject' => $subject->name, 'title' => $quiz->title,
            'date' => SchoolDates::day($school, $closes->toDateString()).' '.$closes->format('H:i')]);
        $selves = Student::query()->whereIn('id', $students)->whereNotNull('user_id')->pluck('user_id')->map(intval(...))->all();

        $this->notifier->send(self::SET_PARENT, $this->families->parentsOf($students), $message);
        $this->notifier->send(self::SET_STUDENT, array_values($selves), $message);
    }

    private function isElective(int $classId, int $subjectId): bool
    {
        return ClassSubject::query()->where('class_id', $classId)->where('subject_id', $subjectId)->where('is_elective', true)->exists();
    }

    /**
     * @template T
     *
     * @param  list<T>  $list
     * @return list<T>
     */
    private function maybeShuffle(array $list, bool $shuffle): array
    {
        if ($shuffle) {
            shuffle($list);
        }

        return $list;
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
