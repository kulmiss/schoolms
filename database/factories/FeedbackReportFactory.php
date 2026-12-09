<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FeedbackReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedbackReport>
 */
class FeedbackReportFactory extends Factory
{
    protected $model = FeedbackReport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'bug', 'message' => fake()->sentence(), 'status' => 'new'];
    }
}
