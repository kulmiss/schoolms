<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Invitation;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'role_key' => null,
            'token_hash' => Invitation::hashSecret(Str::random(40)),
            'code_hash' => Invitation::hashSecret(Str::random(10)),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }
}
