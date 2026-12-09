<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'name' => fake()->city().' Branch',
            'code' => Str::upper(Str::random(6)),
            'is_main' => false,
        ];
    }
}
