<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Timetable\Models\TeacherUnavailability;

/**
 * @extends Factory<TeacherUnavailability>
 */
class TeacherUnavailabilityFactory extends Factory
{
    protected $model = TeacherUnavailability::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'weekday' => 1, 'period_id' => null];
    }
}
