<?php

declare(strict_types=1);

namespace Modules\Surveys\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Surveys\Database\Factories\SurveyRecipientFactory;

/**
 * A parent a survey was sent to; answered is yes/no only (D150).
 *
 * @property int $id
 * @property int $survey_id
 * @property int $user_id
 * @property bool $answered
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SurveyRecipientFactory::class)]
class SurveyRecipient extends Model
{
    /** @use HasFactory<SurveyRecipientFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'survey_recipients';

    protected $fillable = ['school_id', 'survey_id', 'user_id', 'answered'];

    protected function casts(): array
    {
        return ['answered' => 'boolean'];
    }
}
