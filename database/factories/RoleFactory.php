<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Role;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'key' => null,
            'name' => fake()->jobTitle(),
            'is_system' => false,
            'permissions' => [],
            'field_access' => [],
        ];
    }
}
