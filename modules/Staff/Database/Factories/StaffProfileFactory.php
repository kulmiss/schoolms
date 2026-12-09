<?php

declare(strict_types=1);

namespace Modules\Staff\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Staff\Models\StaffProfile;

/**
 * @extends Factory<StaffProfile>
 */
class StaffProfileFactory extends Factory
{
    protected $model = StaffProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'staff_no' => 'S'.fake()->unique()->numerify('#######'), 'job_title' => 'Teacher'];
    }
}
