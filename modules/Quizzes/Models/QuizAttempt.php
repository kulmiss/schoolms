<?php

declare(strict_types=1);

namespace Modules\Quizzes\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Quizzes\Database\Factories\QuizAttemptFactory;

/**
 * One try by a student at a quiz (D144: tab leaves are counted).
 *
 * @property int $id
 * @property string $ulid
 * @property int $quiz_id
 * @property int $student_id
 * @property int $number
 * @property Carbon $started_at
 * @property Carbon $due_at
 * @property Carbon|null $submitted_at
 * @property list<array{item: int, choices: list<int>}> $layout
 * @property array<int, mixed> $answers item id => answer
 * @property int|null $score
 * @property int $total
 * @property int $tab_leaves
 * @property-read Quiz|null $quiz
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(QuizAttemptFactory::class)]
class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'quiz_attempts';

    protected $fillable = ['school_id', 'quiz_id', 'student_id', 'number', 'started_at', 'due_at', 'submitted_at', 'layout', 'answers', 'score', 'total', 'tab_leaves'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'due_at' => 'datetime', 'submitted_at' => 'datetime', 'layout' => 'array', 'answers' => 'array'];
    }

    /** @return BelongsTo<Quiz, $this> */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
