<?php

declare(strict_types=1);

namespace Modules\Surveys\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyRecipient;

/**
 * @extends Factory<SurveyRecipient>
 */
class SurveyRecipientFactory extends Factory
{
    protected $model = SurveyRecipient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['survey_id' => Survey::factory(), 'user_id' => User::factory(), 'answered' => false];
    }
}
