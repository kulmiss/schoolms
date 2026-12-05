<?php

declare(strict_types=1);

namespace Modules\Behaviour\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Behaviour\Models\BehaviourCategory;

/**
 * @extends Factory<BehaviourCategory>
 */
class BehaviourCategoryFactory extends Factory
{
    protected $model = BehaviourCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'merit', 'name' => 'Helping others', 'active' => true, 'position' => 1];
    }
}
