<?php

declare(strict_types=1);

namespace Modules\Quizzes\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Subject;
use Modules\Quizzes\Marking;
use Modules\Quizzes\Models\QuizQuestion;
use Modules\Quizzes\QuizDesk;

/** The question bank, one subject at a time (D121, D141). */
final class BankController extends Controller
{
    public function __construct(private readonly QuizDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:30']]);
        $subject = Subject::query()->where('ulid', $data['subject'])->first();
        $user = $this->currentUser($request);

        if ($subject === null || ! $this->desk->mayUseSubject($user, $subject->id)) {
            abort(404);
        }

        return response()->json(['data' => QuizQuestion::query()->where('subject_id', $subject->id)->orderBy('id')->get()
            ->map(fn (QuizQuestion $q): array => $this->present($q) + ['can_edit' => $this->desk->mayEditQuestion($user, $q)])->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $subject = Subject::query()->where('ulid', (string) $request->input('subject'))->first();

        if ($subject === null || ! $this->desk->mayUseSubject($user, $subject->id)) {
            throw ValidationException::withMessages(['subject' => __('This subject cannot be found.')]);
        }

        $question = QuizQuestion::query()->create(Marking::clean($this->input($request))
            + ['subject_id' => $subject->id, 'created_by' => $this->desk->membershipOf($user)]);

        return response()->json($this->present($question) + ['can_edit' => true], 201);
    }

    public function update(Request $request, QuizQuestion $question): JsonResponse
    {
        $this->desk->mayEditQuestion($this->currentUser($request), $question) || abort(403);
        $question->update(Marking::clean($this->input($request)));

        return response()->json($this->present($question) + ['can_edit' => true]);
    }

    public function destroy(Request $request, QuizQuestion $question): JsonResponse
    {
        $this->desk->mayEditQuestion($this->currentUser($request), $question) || abort(403);
        // Quizzes keep their own copy, so they do not change.
        $question->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        return $request->only(['kind', 'text', 'points', 'choices', 'correct', 'is_true', 'accepted', 'value', 'range']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(QuizQuestion $q): array
    {
        return ['id' => $q->ulid, 'kind' => $q->kind, 'text' => $q->text, 'points' => $q->points, 'choices' => $q->choices,
            'answer' => $q->answer];
    }
}
