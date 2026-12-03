<?php

declare(strict_types=1);

namespace Modules\Surveys\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Surveys\Database\Factories\SurveyResponseFactory;

/**
 * The answers of one parent; no person and no time when the survey is anonymous (D150).
 *
 * @property int $id
 * @property int $survey_id
 * @property int|null $user_id
 * @property array<int, mixed> $answers question id => answer
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SurveyResponseFactory::class)]
class SurveyResponse extends Model
{
    /** @use HasFactory<SurveyResponseFactory> */
    use BelongsToSchool, HasFactory;

    /** No times are kept: for anonymous surveys a time could point to the parent (D150). */
    public $timestamps = false;

    protected $table = 'survey_responses';

    protected $fillable = ['school_id', 'survey_id', 'user_id', 'answers'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
