<?php

declare(strict_types=1);

namespace Modules\Surveys\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Surveys\Models\Survey;

/**
 * @extends Factory<Survey>
 */
class SurveyFactory extends Factory
{
    protected $model = Survey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => 'Lunch survey', 'anonymous' => true, 'closes_on' => '2026-10-30'];
    }
}
