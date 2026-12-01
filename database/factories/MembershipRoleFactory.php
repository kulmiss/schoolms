<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Isolation tests create these inside one school, so the membership and role
 * come from that same school.
 *
 * @extends Factory<MembershipRole>
 */
class MembershipRoleFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'membership_id' => Membership::factory(),
            'role_id' => Role::factory(),
            'branch_id' => null,
        ];
    }
}
