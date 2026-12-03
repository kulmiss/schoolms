<?php

declare(strict_types=1);

namespace Modules\Surveys\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyQuestion;

/**
 * @extends Factory<SurveyQuestion>
 */
class SurveyQuestionFactory extends Factory
{
    protected $model = SurveyQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['survey_id' => Survey::factory(), 'position' => 1, 'kind' => 'rating', 'text' => 'How is lunch?', 'choices' => null, 'required' => true];
    }
}
