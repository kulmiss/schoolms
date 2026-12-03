<?php

declare(strict_types=1);

namespace Modules\Surveys\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyResponse;

/**
 * @extends Factory<SurveyResponse>
 */
class SurveyResponseFactory extends Factory
{
    protected $model = SurveyResponse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['survey_id' => Survey::factory(), 'user_id' => null, 'answers' => []];
    }
}
