<?php

declare(strict_types=1);

namespace Modules\Finance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Finance\Models\FinanceCategory;

/**
 * @extends Factory<FinanceCategory>
 */
class FinanceCategoryFactory extends Factory
{
    protected $model = FinanceCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'expense', 'name' => fake()->unique()->word(), 'sort' => 0];
    }
}
