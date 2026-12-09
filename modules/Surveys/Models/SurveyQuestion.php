<?php

declare(strict_types=1);

namespace Modules\Surveys\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Surveys\Database\Factories\SurveyQuestionFactory;

/**
 * One question of a survey (D152).
 *
 * @property int $id
 * @property int $survey_id
 * @property int $position
 * @property string $kind
 * @property string $text
 * @property list<string>|null $choices
 * @property bool $required
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SurveyQuestionFactory::class)]
class SurveyQuestion extends Model
{
    /** @use HasFactory<SurveyQuestionFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'survey_questions';

    protected $fillable = ['school_id', 'survey_id', 'position', 'kind', 'text', 'choices', 'required'];

    protected function casts(): array
    {
        return ['choices' => 'array', 'required' => 'boolean'];
    }
}
