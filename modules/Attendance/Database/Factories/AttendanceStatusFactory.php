<?php

declare(strict_types=1);

namespace Modules\Attendance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Attendance\Models\AttendanceStatus;

/**
 * @extends Factory<AttendanceStatus>
 */
class AttendanceStatusFactory extends Factory
{
    protected $model = AttendanceStatus::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['key' => null, 'name' => 'Sick '.fake()->unique()->numberBetween(1, 99999), 'code' => 'S', 'color' => 'blue', 'counts_as' => 'excused', 'sort' => 50];
    }
}
