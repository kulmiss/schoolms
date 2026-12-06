<?php

declare(strict_types=1);

namespace Modules\Quizzes\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Quizzes\Database\Factories\QuizItemFactory;

/**
 * A question copied into a quiz (bank edits never change it).
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $position
 * @property string $kind
 * @property string $text
 * @property list<string>|null $choices
 * @property mixed $answer
 * @property int $points
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(QuizItemFactory::class)]
class QuizItem extends Model
{
    /** @use HasFactory<QuizItemFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'quiz_items';

    protected $fillable = ['school_id', 'quiz_id', 'position', 'kind', 'text', 'choices', 'answer', 'points'];

    protected function casts(): array
    {
        return ['choices' => 'array', 'answer' => 'json'];
    }
}
