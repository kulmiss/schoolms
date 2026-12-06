<?php

declare(strict_types=1);

namespace Modules\Surveys;

use App\Access\Access;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyQuestion;
use Modules\Surveys\Models\SurveyRecipient;
use Modules\Surveys\Models\SurveyResponse;
use Modules\Surveys\Models\SurveyTarget;

/** Surveys for parents: making, sending, answering, totals (D149–D152). */
final class SurveyDesk
{
    public const TOLD_PARENT = 'surveys.parent';

    public const KINDS = ['one', 'many', 'rating', 'text'];

    public const MAX_QUESTIONS = 30;

    public const MAX_CHOICES = 10;

    public const DAYS_AHEAD = 90;

    public function __construct(
        private readonly Access $access,
        private readonly Families $families,
        private readonly Notifier $notifier,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * Makes or changes a survey that is not sent yet.
     *
     * @param  array{title: string, intro: string|null, anonymous: bool, closes_on: string, targets: list<array{kind: string, id: string|null}>,
     *     questions: list<array<string, mixed>>}  $data
     */
    public function save(User $user, ?Survey $survey, array $data): Survey
    {
        if ($survey?->sent_at !== null) {
            throw ValidationException::withMessages(['survey' => __('A survey cannot be changed after it is sent.')]);
        }

        $targets = $this->targets($data['targets']);
        $questions = $this->questions($data['questions']);
        $this->checkLastDay($data['closes_on']);

        return DB::transaction(function () use ($user, $survey, $data, $targets, $questions): Survey {
            $fields = ['title' => $data['title'], 'intro' => $data['intro'], 'anonymous' => $data['anonymous'], 'closes_on' => $data['closes_on']];

            if ($survey === null) {
                $survey = Survey::query()->create($fields + ['created_by' => $this->access->membership($user)?->id]);
            } else {
                $survey->update($fields);
                SurveyTarget::query()->where('survey_id', $survey->id)->delete();
                SurveyQuestion::query()->where('survey_id', $survey->id)->delete();
            }

            foreach ($targets as $target) {
                SurveyTarget::query()->create($target + ['survey_id' => $survey->id]);
            }

            foreach ($questions as $i => $q) {
                SurveyQuestion::query()->create($q + ['survey_id' => $survey->id, 'position' => $i + 1]);
            }

            return $survey;
        });
    }

    /** Sends it: the parents of the students in its targets now; each is told once. Returns how many. */
    public function send(Survey $survey): int
    {
        $school = $this->school();

        $count = DB::transaction(function () use ($survey): int {
            $fresh = Survey::query()->whereKey($survey->id)->lockForUpdate()->firstOrFail();

            if ($fresh->sent_at !== null) {
                throw ValidationException::withMessages(['survey' => __('This survey was already sent.')]);
            }

            $this->checkLastDay($fresh->closes_on->toDateString());
            $parents = $this->families->parentsOf($this->studentsOf($fresh));

            if ($parents === []) {
                throw ValidationException::withMessages(['targets' => __('No parents would get this survey. Choose other classes.')]);
            }

            foreach ($parents as $userId) {
                SurveyRecipient::query()->create(['survey_id' => $fresh->id, 'user_id' => $userId]);
            }

            $fresh->update(['sent_at' => now()]);

            return count($parents);
        });

        $this->notifier->send(self::TOLD_PARENT, array_values(SurveyRecipient::query()->where('survey_id', $survey->id)->pluck('user_id')->map(intval(...))->all()),
            Message::lang('surveys.notify.title', 'surveys.notify.body', ['title' => $survey->title,
                'date' => SchoolDates::day($school, $survey->closes_on->toDateString())], '/portal/surveys/'.$survey->ulid));

        return $count;
    }

    /** Sent, and the last day has not passed (school time). */
    public function isOpen(Survey $survey): bool
    {
        return $survey->sent_at !== null && $this->today() <= $survey->closes_on->toDateString();
    }

    public function recipient(User $user, Survey $survey): ?SurveyRecipient
    {
        return SurveyRecipient::query()->where('survey_id', $survey->id)->where('user_id', $user->id)->first();
    }

    /**
     * A parent answers, once (D151). Anonymous: the answer keeps no person (D150).
     *
     * @param  array<array-key, mixed>  $given  question id => answer
     */
    public function answer(User $user, Survey $survey, array $given): void
    {
        $this->isOpen($survey) || throw ValidationException::withMessages(['survey' => __('This survey is closed.')]);
        $answers = $this->checkAnswers($survey, $given);

        DB::transaction(function () use ($user, $survey, $answers): void {
            $recipient = SurveyRecipient::query()->where('survey_id', $survey->id)->where('user_id', $user->id)->lockForUpdate()->first();
            $recipient !== null || abort(404);

            if ($recipient->answered) {
                throw ValidationException::withMessages(['survey' => __('You have already answered this survey.')]);
            }

            SurveyResponse::query()->create(['survey_id' => $survey->id, 'user_id' => $survey->anonymous ? null : $user->id, 'answers' => $answers]);
            $recipient->update(['answered' => true]);
        });
    }

    /**
     * Totals per question. Texts in A–Z order, so their order cannot point to a person (D150).
     *
     * @return list<array<string, mixed>>
     */
    public function totals(Survey $survey): array
    {
        $responses = SurveyResponse::query()->where('survey_id', $survey->id)->get();
        $out = [];

        foreach (SurveyQuestion::query()->where('survey_id', $survey->id)->orderBy('position')->get() as $q) {
            $given = $responses->map(fn (SurveyResponse $r): mixed => $r->answers[$q->id] ?? null)->filter(fn (mixed $a): bool => $a !== null)->values();
            $row = ['id' => $q->id, 'kind' => $q->kind, 'text' => $q->text, 'answered' => $given->count()];

            $out[] = $row + match ($q->kind) {
                'one', 'many' => ['choices' => array_map(fn (string $choice, int $i): array => ['text' => $choice,
                    'count' => $given->filter(fn (mixed $a): bool => $q->kind === 'one' ? $a === $i : is_array($a) && in_array($i, $a, true))->count()],
                    $q->choices ?? [], array_keys($q->choices ?? []))],
                'rating' => ['average' => $given->isEmpty() ? null : round((float) $given->avg(), 1),
                    'counts' => array_map(fn (int $n): int => $given->filter(fn (mixed $a): bool => $a === $n)->count(), [1, 2, 3, 4, 5])],
                default => ['texts' => $given->map(fn (mixed $a): string => (string) $a)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all()],
            };
        }

        return $out;
    }

    /**
     * Students in the targets now.
     *
     * @return list<int>
     */
    public function studentsOf(Survey $survey): array
    {
        $year = Enrollments::currentYear();

        if ($year === null) {
            return [];
        }

        $sections = [];

        foreach (SurveyTarget::query()->where('survey_id', $survey->id)->get() as $t) {
            $ids = match ($t->kind) {
                'school' => Section::query()->pluck('id')->all(),
                'class' => Section::query()->where('class_id', $t->target_id)->pluck('id')->all(),
                default => [$t->target_id],
            };
            array_push($sections, ...array_map(intval(...), $ids));
        }

        return array_values(Enrollment::query()->where('academic_year_id', $year->id)->whereIn('section_id', array_unique($sections))
            ->whereNull('ends_on')->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))
            ->pluck('student_id')->map(intval(...))->unique()->all());
    }

    /**
     * @param  list<array{kind: string, id: string|null}>  $raw
     * @return list<array{kind: string, target_id: int|null, label: string}>
     */
    private function targets(array $raw): array
    {
        $out = [];

        foreach ($raw as $t) {
            $out[] = match ($t['kind']) {
                'school' => ['kind' => 'school', 'target_id' => null, 'label' => 'Whole school'],
                'class' => ($class = SchoolClass::query()->where('ulid', (string) $t['id'])->first()) !== null
                    ? ['kind' => 'class', 'target_id' => $class->id, 'label' => $class->name] : $this->badTarget(),
                'section' => ($section = Section::query()->with('schoolClass')->where('ulid', (string) $t['id'])->first()) !== null
                    ? ['kind' => 'section', 'target_id' => $section->id, 'label' => $section->label()] : $this->badTarget(),
                default => $this->badTarget(),
            };
        }

        return $out !== [] ? $out : $this->badTarget();
    }

    private function badTarget(): never
    {
        throw ValidationException::withMessages(['targets' => __('Choose who gets the survey.')]);
    }

    /**
     * @param  list<array<string, mixed>>  $raw
     * @return list<array{kind: string, text: string, choices: list<string>|null, required: bool}>
     */
    private function questions(array $raw): array
    {
        if ($raw === [] || count($raw) > self::MAX_QUESTIONS) {
            throw ValidationException::withMessages(['questions' => __('Add 1 to 30 questions.')]);
        }

        $out = [];

        foreach ($raw as $i => $q) {
            $n = $i + 1;
            $kind = is_string($q['kind'] ?? null) && in_array($q['kind'], self::KINDS, true) ? $q['kind']
                : throw ValidationException::withMessages(["questions.$i" => __('Question :n: choose its kind.', ['n' => $n])]);
            $text = is_string($q['text'] ?? null) ? trim($q['text']) : '';

            if ($text === '' || mb_strlen($text) > 500) {
                throw ValidationException::withMessages(["questions.$i" => __('Question :n: write the question (up to 500 letters).', ['n' => $n])]);
            }

            $choices = null;

            if ($kind === 'one' || $kind === 'many') {
                $choices = array_values(array_filter(array_map(fn (mixed $c): string => is_string($c) ? trim($c) : '',
                    is_array($q['choices'] ?? null) ? $q['choices'] : []), fn (string $c): bool => $c !== ''));

                if (count($choices) < 2 || count($choices) > self::MAX_CHOICES || array_filter($choices, fn (string $c): bool => mb_strlen($c) > 200) !== []
                    || count(array_unique(array_map(mb_strtolower(...), $choices))) !== count($choices)) {
                    throw ValidationException::withMessages(["questions.$i" => __('Question :n: write 2 to 10 different choices.', ['n' => $n])]);
                }
            }

            $out[] = ['kind' => $kind, 'text' => $text, 'choices' => $choices, 'required' => filter_var($q['required'] ?? false, FILTER_VALIDATE_BOOL)];
        }

        return $out;
    }

    /**
     * @param  array<array-key, mixed>  $given
     * @return array<int, mixed>
     */
    private function checkAnswers(Survey $survey, array $given): array
    {
        $answers = [];

        foreach (SurveyQuestion::query()->where('survey_id', $survey->id)->orderBy('position')->get() as $q) {
            $raw = $given[$q->id] ?? $given[(string) $q->id] ?? null;
            $count = count($q->choices ?? []);
            $value = match ($q->kind) {
                'one' => is_int($raw) && $raw >= 0 && $raw < $count ? $raw : null,
                'many' => is_array($raw) && $raw !== [] && array_filter($raw, fn (mixed $c): bool => ! is_int($c) || $c < 0 || $c >= $count) === []
                    ? array_values(array_unique($raw)) : null,
                'rating' => is_int($raw) && $raw >= 1 && $raw <= 5 ? $raw : null,
                default => is_string($raw) && trim($raw) !== '' ? mb_substr(trim($raw), 0, 2000) : null,
            };

            if ($value === null && $raw !== null && $raw !== '' && $raw !== []) {
                throw ValidationException::withMessages(["answers.{$q->id}" => __('Check your answer to “:q”.', ['q' => $q->text])]);
            }

            if ($value === null && $q->required) {
                throw ValidationException::withMessages(["answers.{$q->id}" => __('Please answer “:q”.', ['q' => $q->text])]);
            }

            if ($value !== null) {
                $answers[$q->id] = $value;
            }
        }

        return $answers;
    }

    private function checkLastDay(string $day): void
    {
        $today = $this->today();

        if ($day < $today || $day > CarbonImmutable::parse($today)->addDays(self::DAYS_AHEAD)->toDateString()) {
            throw ValidationException::withMessages(['closes_on' => __('The last day must be from today to 90 days ahead.')]);
        }
    }

    private function today(): string
    {
        return CarbonImmutable::now($this->school()->timezone)->toDateString();
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
