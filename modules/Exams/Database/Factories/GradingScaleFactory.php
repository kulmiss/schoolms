<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Exams\Models\GradingScale;

/**
 * @extends Factory<GradingScale>
 */
class GradingScaleFactory extends Factory
{
    protected $model = GradingScale::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['key' => null, 'name' => 'Scale '.fake()->unique()->numberBetween(1, 99999), 'kind' => 'marks'];
    }
}
