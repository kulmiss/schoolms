<?php

declare(strict_types=1);

namespace Modules\Quizzes\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Carbon\CarbonImmutable;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Quizzes\QuizDesk;
use Modules\Students\Models\Student;

/** Portal: quizzes open now, and the latest scores (D143). */
final class QuizzesCard implements PortalCard
{
    public function __construct(private readonly QuizDesk $desk) {}

    public function order(): int
    {
        return 35;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);

        if ($student === null) {
            return null;
        }

        $quizzes = $this->desk->forStudent($student);

        if ($quizzes->isEmpty()) {
            return null;
        }

        $now = CarbonImmutable::now();
        $open = $quizzes->filter(fn (Quiz $q): bool => $now->gte($q->opens_at) && $now->lt($q->closes_at))->count();
        $titles = $quizzes->pluck('title', 'id');
        $latest = QuizAttempt::query()->where('student_id', $student->id)->whereIn('quiz_id', $quizzes->pluck('id'))->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')->orderByDesc('id')->limit(3)->get();

        return [
            'title' => 'quizzes.portal.title',
            'lines' => [
                ['label' => 'quizzes.portal.open', 'value' => (string) $open, 'tone' => $open > 0 ? 'bad' : 'good'],
                ...array_values($latest->map(fn (QuizAttempt $a): array => ['label' => 'quizzes.portal.score',
                    'value' => ($titles[$a->quiz_id] ?? '').': '.$a->score.'/'.$a->total])->all()),
            ],
            'link' => '/portal/quizzes/'.$student->ulid,
        ];
    }
}
