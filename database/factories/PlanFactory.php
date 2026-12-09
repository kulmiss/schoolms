<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => Str::lower(Str::random(8)),
            'name' => 'Test plan',
            'sort' => 9,
            'max_students' => null,
            'max_branches' => null,
            'max_staff' => null,
            'storage_mb' => null,
            'is_active' => true,
        ];
    }
}
