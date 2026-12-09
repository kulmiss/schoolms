<?php

declare(strict_types=1);

namespace Modules\Quizzes\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Quizzes\Marking;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Quizzes\Models\QuizItem;
use Modules\Quizzes\QuizDesk;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/** Students take quizzes; students and parents see the scores, and the answers once the quiz closes (D143). */
final class TakeController extends Controller
{
    public function __construct(
        private readonly QuizDesk $desk,
        private readonly Families $families,
    ) {}

    /** One student's quizzes: open, coming and closed, with their tries. */
    public function portal(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->families->mayView($user, $student->id) || abort(404);
        $self = $this->families->selfStudentId($user->id) === $student->id;
        $now = CarbonImmutable::now();
        $quizzes = $this->desk->forStudent($student);

        foreach ($quizzes as $quiz) {
            $this->desk->settleFor($quiz->id, $student->id);
        }

        $tries = QuizAttempt::query()->where('student_id', $student->id)->whereIn('quiz_id', $quizzes->pluck('id'))->orderBy('number')->get()->groupBy('quiz_id');

        return response()->json(['self' => $self, 'data' => array_values($quizzes->map(function (Quiz $q) use ($tries, $now, $self): array {
            $mine = $tries->get($q->id) ?? collect();
            $done = $mine->whereNotNull('submitted_at');
            $state = $now->lt($q->opens_at) ? 'upcoming' : ($now->lt($q->closes_at) ? 'open' : 'closed');
            $running = $mine->firstWhere('submitted_at', null);

            return ['id' => $q->ulid, 'title' => $q->title, 'subject' => $q->subject?->name, 'instructions' => $q->instructions,
                'opens_at' => $q->opens_at->toIso8601ZuluString(), 'closes_at' => $q->closes_at->toIso8601ZuluString(),
                'minutes' => $q->minutes, 'attempts' => $q->attempts, 'state' => $state,
                'questions' => QuizItem::query()->where('quiz_id', $q->id)->count(),
                'tries' => array_values($done->map(fn (QuizAttempt $a): array => ['id' => $a->ulid, 'score' => $a->score, 'total' => $a->total,
                    'submitted_at' => $a->submitted_at?->toIso8601ZuluString()])->all()),
                'running' => $self && $running !== null ? $running->ulid : null,
                'can_start' => $self && $state === 'open' && $running === null && $mine->count() < $q->attempts];
        })->all())]);
    }

    public function start(Request $request, Quiz $quiz): JsonResponse
    {
        $attempt = $this->desk->start($this->currentUser($request), $quiz);

        return response()->json($this->present($attempt, true), 201);
    }

    public function show(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->desk->maySeeAttempt($user, $attempt) || abort(404);
        $this->desk->settleFor($attempt->quiz_id, $attempt->student_id);

        return response()->json($this->present($attempt->refresh(), $this->desk->isOwn($user, $attempt)));
    }

    public function save(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $this->own($request, $attempt);
        $answers = $request->validate(['answers' => ['present', 'array', 'max:'.QuizDesk::MAX_QUESTIONS]])['answers'];

        return response()->json(['saved' => count($this->desk->save($attempt, (array) $answers)->answers)]);
    }

    public function submit(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $this->own($request, $attempt);
        $this->desk->submit($attempt);

        return response()->json($this->present($attempt->refresh(), true));
    }

    public function left(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $this->own($request, $attempt);

        return response()->json(['tab_leaves' => $this->desk->leftTab($attempt)->tab_leaves]);
    }

    private function own(Request $request, QuizAttempt $attempt): void
    {
        $this->desk->isOwn($this->currentUser($request), $attempt) || abort(404);
    }

    /**
     * The attempt as the student (or parent) sees it. Right answers only after the quiz has closed (brief).
     *
     * @return array<string, mixed>
     */
    private function present(QuizAttempt $attempt, bool $own): array
    {
        $quiz = Quiz::withTrashed()->with('subject')->findOrFail($attempt->quiz_id);
        $items = QuizItem::query()->whereIn('id', array_column($attempt->layout, 'item'))->get()->keyBy('id');
        $finished = $attempt->submitted_at !== null;
        $reveal = $finished && now()->gte($quiz->closes_at);

        return ['id' => $attempt->ulid, 'quiz' => ['title' => $quiz->title, 'subject' => $quiz->subject?->name,
            'instructions' => $quiz->instructions, 'closes_at' => $quiz->closes_at->toIso8601ZuluString()],
            'own' => $own, 'number' => $attempt->number, 'due_at' => $attempt->due_at->toIso8601ZuluString(),
            'now' => now()->toIso8601ZuluString(), 'finished' => $finished, 'score' => $finished ? $attempt->score : null, 'total' => $attempt->total,
            'tab_leaves' => $attempt->tab_leaves, 'answers_shown' => $reveal,
            'questions' => array_values(array_filter(array_map(function (array $row) use ($items, $attempt, $reveal): ?array {
                $item = $items->get($row['item']);

                if (! $item instanceof QuizItem) {
                    return null;
                }

                $given = $attempt->answers[$item->id] ?? null;

                return ['id' => $item->id, 'kind' => $item->kind, 'text' => $item->text, 'points' => $item->points,
                    'choices' => $item->kind === 'choice' ? array_map(fn (int $i): array => ['value' => $i, 'text' => $item->choices[$i] ?? ''], $row['choices']) : [],
                    'given' => $given,
                    'right' => $reveal ? Marking::isRight($item->kind, $item->answer, $given) : null,
                    'answer' => $reveal ? $item->answer : null];
            }, $attempt->layout))),
        ];
    }
}
