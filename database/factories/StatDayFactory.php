<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StatDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatDay>
 */
class StatDayFactory extends Factory
{
    protected $model = StatDay::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['source' => 'test', 'on_date' => '2026-10-'.fake()->unique()->numberBetween(10, 28), 'dim' => '', 'metric' => 'count', 'value' => fake()->numberBetween(0, 500)];
    }
}
