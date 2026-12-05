<?php

declare(strict_types=1);

namespace Modules\Attendance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Students\Models\Student;

/**
 * @extends Factory<AttendanceAlert>
 */
class AttendanceAlertFactory extends Factory
{
    protected $model = AttendanceAlert::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['attendance_record_id' => AttendanceRecord::factory(), 'student_id' => Student::factory(), 'kind' => 'absent', 'on_date' => '2026-09-07'];
    }
}
