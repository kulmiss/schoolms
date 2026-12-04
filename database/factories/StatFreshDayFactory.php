<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StatFreshDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatFreshDay>
 */
class StatFreshDayFactory extends Factory
{
    protected $model = StatFreshDay::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['source' => 'test', 'on_date' => '2026-10-'.fake()->unique()->numberBetween(10, 28)];
    }
}
