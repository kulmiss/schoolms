<?php

declare(strict_types=1);

namespace Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyQuestion;
use Modules\Surveys\Models\SurveyRecipient;
use Modules\Surveys\Models\SurveyResponse;
use Modules\Surveys\Models\SurveyTarget;
use Modules\Surveys\SurveyDesk;

/** The office makes and sends surveys and reads the totals; parents answer (D149–D152). */
final class SurveyController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(private readonly SurveyDesk $desk) {}

    /** Classes and sections to send to. */
    public function options(): JsonResponse
    {
        $sections = Section::query()->with('schoolClass')->get()->sortBy(fn (Section $s): string => $s->label());

        return response()->json(['classes' => array_values($sections->groupBy('class_id')->map(fn ($list): array => [
            'id' => $list->first()?->schoolClass?->ulid, 'name' => $list->first()?->schoolClass?->name,
            'sections' => array_values($list->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->label()])->all())])
            ->filter(fn (array $c): bool => $c['id'] !== null)->values()->all())]);
    }

    public function index(Request $request): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']])['page'] ?? 1);
        $list = Survey::query()->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE,
            'data' => array_values($list->take(self::PER_PAGE)->map(fn (Survey $s): array => $this->summary($s))->all())]);
    }

    public function store(Request $request): JsonResponse
    {
        $survey = $this->desk->save($this->currentUser($request), null, $this->input($request));

        return response()->json($this->detail($survey), 201);
    }

    public function show(Survey $survey): JsonResponse
    {
        return response()->json($this->detail($survey));
    }

    public function update(Request $request, Survey $survey): JsonResponse
    {
        $this->desk->save($this->currentUser($request), $survey, $this->input($request));

        return response()->json($this->detail($survey->refresh()));
    }

    public function send(Survey $survey): JsonResponse
    {
        return response()->json(['sent' => $this->desk->send($survey)]);
    }

    public function destroy(Survey $survey): JsonResponse
    {
        $survey->delete();

        return response()->json(['ok' => true]);
    }

    /** Totals; with names only when the survey is not anonymous (D150). */
    public function results(Survey $survey): JsonResponse
    {
        $names = $survey->anonymous ? null : array_values(SurveyResponse::query()->where('survey_id', $survey->id)->get()
            ->map(fn (SurveyResponse $r): array => ['name' => (string) User::query()->whereKey($r->user_id)->value('name'), 'answers' => $r->answers])
            ->sortBy('name')->values()->all());

        return response()->json(['anonymous' => $survey->anonymous, 'questions' => $this->desk->totals($survey), 'responses' => $names]
            + $this->counts($survey));
    }

    /** A parent's surveys: open ones first. */
    public function mine(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $mine = SurveyRecipient::query()->where('user_id', $user->id)->pluck('answered', 'survey_id');
        $surveys = Survey::query()->whereIn('id', $mine->keys())->orderByDesc('sent_at')->get();

        return response()->json(['data' => array_values($surveys->map(fn (Survey $s): array => ['id' => $s->ulid, 'title' => $s->title,
            'closes_on' => $s->closes_on->toDateString(), 'open' => $this->desk->isOpen($s), 'answered' => (bool) $mine[$s->id]])
            ->sortBy(fn (array $s): int => $s['open'] && ! $s['answered'] ? 0 : 1)->values()->all())]);
    }

    /** The form for a parent it was sent to. */
    public function form(Request $request, Survey $survey): JsonResponse
    {
        $recipient = $this->desk->recipient($this->currentUser($request), $survey) ?? abort(404);

        return response()->json(['id' => $survey->ulid, 'title' => $survey->title, 'intro' => $survey->intro, 'anonymous' => $survey->anonymous,
            'closes_on' => $survey->closes_on->toDateString(), 'open' => $this->desk->isOpen($survey), 'answered' => $recipient->answered,
            'questions' => $this->questions($survey)]);
    }

    public function answer(Request $request, Survey $survey): JsonResponse
    {
        $answers = $request->validate(['answers' => ['present', 'array', 'max:'.SurveyDesk::MAX_QUESTIONS]])['answers'];
        $this->desk->answer($this->currentUser($request), $survey, (array) $answers);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{title: string, intro: string|null, anonymous: bool, closes_on: string, targets: list<array{kind: string, id: string|null}>,
     *     questions: list<array<string, mixed>>}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'anonymous' => ['required', 'boolean'],
            'closes_on' => ['required', 'date_format:Y-m-d'],
            'targets' => ['required', 'array', 'min:1', 'max:50'],
            'targets.*.kind' => ['required', Rule::in(['school', 'class', 'section'])],
            'targets.*.id' => ['nullable', 'string', 'max:30'],
            'questions' => ['required', 'array', 'min:1', 'max:'.SurveyDesk::MAX_QUESTIONS],
            'questions.*' => ['array'],
        ]);
        $title = trim((string) $data['title']);
        $title !== '' || throw ValidationException::withMessages(['title' => __('Write a title.')]);
        $intro = trim((string) ($data['intro'] ?? ''));

        return ['title' => $title, 'intro' => $intro === '' ? null : $intro, 'anonymous' => (bool) $data['anonymous'],
            'closes_on' => (string) $data['closes_on'],
            'targets' => array_values(array_map(fn (array $t): array => ['kind' => (string) $t['kind'], 'id' => isset($t['id']) ? (string) $t['id'] : null],
                (array) $data['targets'])),
            'questions' => array_values(array_map(fn (mixed $q): array => is_array($q) ? $q : [], (array) $data['questions']))];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Survey $s): array
    {
        return ['id' => $s->ulid, 'title' => $s->title, 'anonymous' => $s->anonymous, 'closes_on' => $s->closes_on->toDateString(),
            'sent_at' => $s->sent_at?->toIso8601ZuluString(), 'open' => $this->desk->isOpen($s),
            'to' => SurveyTarget::query()->where('survey_id', $s->id)->orderBy('id')->pluck('label')->all()] + $this->counts($s);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Survey $s): array
    {
        return $this->summary($s) + ['intro' => $s->intro, 'questions' => $this->questions($s),
            'targets' => array_values(SurveyTarget::query()->where('survey_id', $s->id)->orderBy('id')->get()->map(fn (SurveyTarget $t): array => [
                'kind' => $t->kind, 'label' => $t->label, 'id' => match ($t->kind) {
                    'class' => SchoolClass::query()->whereKey($t->target_id)->value('ulid'),
                    'section' => Section::query()->whereKey($t->target_id)->value('ulid'),
                    default => null,
                }])->all())];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function questions(Survey $s): array
    {
        return array_values(SurveyQuestion::query()->where('survey_id', $s->id)->orderBy('position')->get()
            ->map(fn (SurveyQuestion $q): array => ['id' => $q->id, 'kind' => $q->kind, 'text' => $q->text, 'choices' => $q->choices,
                'required' => $q->required])->all());
    }

    /**
     * @return array{recipients: int, answered: int}
     */
    private function counts(Survey $s): array
    {
        return ['recipients' => SurveyRecipient::query()->where('survey_id', $s->id)->count(),
            'answered' => SurveyRecipient::query()->where('survey_id', $s->id)->where('answered', true)->count()];
    }
}
