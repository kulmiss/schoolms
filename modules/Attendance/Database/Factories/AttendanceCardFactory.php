<?php

declare(strict_types=1);

namespace Modules\Attendance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Attendance\Models\AttendanceCard;
use Modules\Students\Models\Student;

/**
 * @extends Factory<AttendanceCard>
 */
class AttendanceCardFactory extends Factory
{
    protected $model = AttendanceCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['holder_type' => 'student', 'holder_id' => Student::factory(), 'code' => Str::random(32)];
    }
}
