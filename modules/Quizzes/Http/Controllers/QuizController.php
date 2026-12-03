<?php

declare(strict_types=1);

namespace Modules\Quizzes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Teaching;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Quizzes\Models\QuizItem;
use Modules\Quizzes\Models\QuizSection;
use Modules\Quizzes\QuizDesk;
use Modules\Students\Models\Student;

/** Staff: set quizzes, change them, see the results (D121). */
final class QuizController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly QuizDesk $desk,
        private readonly Teaching $teaching,
    ) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json(['sections' => $this->desk->options($this->currentUser($request))
            ->map(fn (array $o): array => ['id' => $o['section']->ulid, 'name' => $o['section']->label(),
                'subjects' => $o['subjects']->map(fn (Subject $s): array => ['id' => $s->ulid, 'name' => $s->name])->values()->all()])
            ->values()->all()]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']])['page'] ?? 1);
        $query = Quiz::query()->with('subject');

        if (! $this->desk->manages($user)) {
            $membership = $this->desk->membershipOf($user);
            $query->where(fn ($q) => $q->where('created_by', $membership ?? 0)
                ->orWhereIn('id', QuizSection::query()->whereIn('section_id', $this->teaching->sectionsOf($membership))->select('quiz_id')));
        }

        $list = $query->orderByDesc('opens_at')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();
        $names = $this->sectionNames($list->take(self::PER_PAGE));

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => array_values($list->take(self::PER_PAGE)
            ->map(fn (Quiz $q): array => $this->summary($q, $user, $names[$q->id] ?? []))->all())]);
    }

    public function store(Request $request): JsonResponse
    {
        $quiz = $this->desk->create($this->currentUser($request), $this->input($request));

        return response()->json(['id' => $quiz->ulid], 201);
    }

    public function show(Request $request, Quiz $quiz): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->desk->maySeeQuiz($user, $quiz) || abort(404);
        $school = School::query()->findOrFail($quiz->school_id);

        return response()->json($this->summary($quiz, $user, $this->sectionNames(collect([$quiz]))[$quiz->id] ?? []) + [
            'instructions' => $quiz->instructions,
            'section_ids' => Section::query()->whereIn('id', $this->desk->sectionIds($quiz))->pluck('ulid')->all(),
            'subject_id' => $quiz->subject?->ulid,
            'opens_local' => $quiz->opens_at->copy()->setTimezone($school->timezone)->format('Y-m-d H:i'),
            'closes_local' => $quiz->closes_at->copy()->setTimezone($school->timezone)->format('Y-m-d H:i'),
            'locked' => $quiz->opens_at->lte(now()) || QuizAttempt::query()->where('quiz_id', $quiz->id)->exists(),
            'items' => QuizItem::query()->where('quiz_id', $quiz->id)->orderBy('position')->get()
                ->map(fn (QuizItem $i): array => ['kind' => $i->kind, 'text' => $i->text, 'choices' => $i->choices, 'answer' => $i->answer,
                    'points' => $i->points])->values()->all(),
        ]);
    }

    public function update(Request $request, Quiz $quiz): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->desk->mayManageQuiz($user, $quiz) || abort(403);
        $this->desk->update($user, $quiz, $this->input($request));

        return response()->json(['id' => $quiz->ulid]);
    }

    public function destroy(Request $request, Quiz $quiz): JsonResponse
    {
        $this->desk->mayManageQuiz($this->currentUser($request), $quiz) || abort(403);
        $quiz->delete();

        return response()->json(['ok' => true]);
    }

    /** Each student it is for: tries, best score, tab leaves (D144). */
    public function results(Request $request, Quiz $quiz): JsonResponse
    {
        $this->desk->maySeeQuiz($this->currentUser($request), $quiz) || abort(404);
        $this->desk->settleFor($quiz->id);
        $students = Student::query()->whereIn('id', $this->desk->studentsOf($quiz))->orderBy('first_name')->orderBy('last_name')->get();
        $tries = QuizAttempt::query()->where('quiz_id', $quiz->id)->get()->groupBy('student_id');

        return response()->json(['total' => (int) QuizItem::query()->where('quiz_id', $quiz->id)->sum('points'),
            'data' => array_values($students->map(function (Student $s) use ($tries): array {
                /** @var Collection<int, QuizAttempt> $mine */
                $mine = $tries->get($s->id) ?? collect();
                $done = $mine->whereNotNull('submitted_at');

                return ['student' => $s->ulid, 'name' => $s->fullName(), 'tries' => $mine->count(),
                    'best' => $done->isEmpty() ? null : (int) $done->max('score'), 'running' => $mine->whereNull('submitted_at')->isNotEmpty(),
                    'tab_leaves' => (int) $mine->sum('tab_leaves'),
                    'last' => $done->isEmpty() ? null : $done->sortByDesc('submitted_at')->first()?->submitted_at?->toIso8601ZuluString()];
            })->all())]);
    }

    /**
     * @return array{sections: list<string>, subject: string, title: string, instructions: string|null, opens_at: string,
     *     closes_at: string, minutes: int|null, attempts: int, shuffle: bool, questions: list<string>}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'sections' => ['required', 'array', 'min:1', 'max:20'], 'sections.*' => ['string', 'max:30'],
            'subject' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'opens_at' => ['required', 'string', 'max:16'],
            'closes_at' => ['required', 'string', 'max:16'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:300'],
            'attempts' => ['required', 'integer', 'min:1', 'max:5'],
            'shuffle' => ['required', 'boolean'],
            'questions' => ['required', 'array', 'min:1', 'max:'.QuizDesk::MAX_QUESTIONS], 'questions.*' => ['string', 'max:30'],
        ]);
        $title = trim((string) $data['title']);
        $title !== '' || throw ValidationException::withMessages(['title' => __('Write a title.')]);
        $instructions = trim((string) ($data['instructions'] ?? ''));

        return ['sections' => array_values(array_map(strval(...), (array) $data['sections'])), 'subject' => (string) $data['subject'],
            'title' => $title, 'instructions' => $instructions === '' ? null : $instructions, 'opens_at' => (string) $data['opens_at'],
            'closes_at' => (string) $data['closes_at'], 'minutes' => isset($data['minutes']) ? (int) $data['minutes'] : null,
            'attempts' => (int) $data['attempts'], 'shuffle' => (bool) $data['shuffle'],
            'questions' => array_values(array_map(strval(...), (array) $data['questions']))];
    }

    /**
     * @param  list<string>  $sections
     * @return array<string, mixed>
     */
    private function summary(Quiz $quiz, User $user, array $sections): array
    {
        $now = CarbonImmutable::now();

        return ['id' => $quiz->ulid, 'title' => $quiz->title, 'subject' => $quiz->subject?->name, 'sections' => $sections,
            'opens_at' => $quiz->opens_at->toIso8601ZuluString(), 'closes_at' => $quiz->closes_at->toIso8601ZuluString(),
            'minutes' => $quiz->minutes, 'attempts' => $quiz->attempts, 'shuffle' => $quiz->shuffle,
            'state' => $now->lt($quiz->opens_at) ? 'upcoming' : ($now->lt($quiz->closes_at) ? 'open' : 'closed'),
            'questions' => QuizItem::query()->where('quiz_id', $quiz->id)->count(),
            'by' => $quiz->created_by === null ? null : Membership::withTrashed()->with('user:id,name')->find($quiz->created_by)?->user?->name,
            'can_manage' => $this->desk->mayManageQuiz($user, $quiz)];
    }

    /**
     * @param  Collection<int, Quiz>  $quizzes
     * @return array<int, list<string>>
     */
    private function sectionNames(Collection $quizzes): array
    {
        $links = QuizSection::query()->whereIn('quiz_id', $quizzes->pluck('id'))->get();
        $sections = Section::query()->with('schoolClass')->whereIn('id', $links->pluck('section_id')->unique())->get()->keyBy('id');

        return $links->groupBy('quiz_id')->map(fn (Collection $l): array => array_values($l
            ->map(fn (QuizSection $qs): string => $sections->get($qs->section_id)?->label() ?? '')->filter()->sort()->all()))->all();
    }
}
