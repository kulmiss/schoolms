<?php

declare(strict_types=1);

namespace Modules\Surveys\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyTarget;

/**
 * @extends Factory<SurveyTarget>
 */
class SurveyTargetFactory extends Factory
{
    protected $model = SurveyTarget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['survey_id' => Survey::factory(), 'kind' => 'school', 'target_id' => null, 'label' => 'Whole school'];
    }
}
