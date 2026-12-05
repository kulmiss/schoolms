<?php

declare(strict_types=1);

namespace Modules\Quizzes\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Models\Subject;
use Modules\Quizzes\Database\Factories\QuizQuestionFactory;

/**
 * A question in the bank of one subject (D141).
 *
 * @property int $id
 * @property string $ulid
 * @property int $subject_id
 * @property string $kind
 * @property string $text
 * @property list<string>|null $choices
 * @property mixed $answer
 * @property int $points
 * @property int|null $created_by
 * @property-read Subject|null $subject
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(QuizQuestionFactory::class)]
class QuizQuestion extends Model implements RecyclableModel
{
    /** @use HasFactory<QuizQuestionFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'quiz_questions';

    protected $fillable = ['school_id', 'subject_id', 'kind', 'text', 'choices', 'answer', 'points', 'created_by'];

    protected function casts(): array
    {
        return ['choices' => 'array', 'answer' => 'json'];
    }

    public function activityLabel(): ?string
    {
        return mb_substr($this->text, 0, 80);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
