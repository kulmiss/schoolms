<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Membership;
use App\Models\User;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Membership>
 */
class MembershipFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'user_id' => User::factory(),
            'status' => Membership::STATUS_ACTIVE,
        ];
    }
}
