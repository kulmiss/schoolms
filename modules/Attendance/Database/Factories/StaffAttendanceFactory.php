<?php

declare(strict_types=1);

namespace Modules\Attendance\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Attendance\Models\StaffAttendance;

/**
 * @extends Factory<StaffAttendance>
 */
class StaffAttendanceFactory extends Factory
{
    protected $model = StaffAttendance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'on_date' => '2026-09-07', 'checked_in_at' => '2026-09-07 05:00:00', 'method' => 'self'];
    }
}
