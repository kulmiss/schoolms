<?php

declare(strict_types=1);

namespace Modules\Attendance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Students\Models\Student;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    protected $model = AttendanceRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['attendance_session_id' => AttendanceSession::factory(), 'student_id' => Student::factory(), 'status_id' => AttendanceStatus::factory(), 'on_date' => '2026-09-07'];
    }
}
