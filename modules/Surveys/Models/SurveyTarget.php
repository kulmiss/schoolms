<?php

declare(strict_types=1);

namespace Modules\Surveys\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Surveys\Database\Factories\SurveyTargetFactory;

/**
 * Who a survey is for, as chosen (school, class, section).
 *
 * @property int $id
 * @property int $survey_id
 * @property string $kind
 * @property int|null $target_id
 * @property string $label
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SurveyTargetFactory::class)]
class SurveyTarget extends Model
{
    /** @use HasFactory<SurveyTargetFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'survey_targets';

    protected $fillable = ['school_id', 'survey_id', 'kind', 'target_id', 'label'];
}
