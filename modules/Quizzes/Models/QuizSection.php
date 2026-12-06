<?php

declare(strict_types=1);

namespace Modules\Quizzes\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Quizzes\Database\Factories\QuizSectionFactory;

/**
 * A section a quiz is set for.
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $section_id
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(QuizSectionFactory::class)]
class QuizSection extends Model
{
    /** @use HasFactory<QuizSectionFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'quiz_sections';

    protected $fillable = ['school_id', 'quiz_id', 'section_id'];
}
