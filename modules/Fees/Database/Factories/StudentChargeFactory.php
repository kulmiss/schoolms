<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;

/**
 * @extends Factory<StudentCharge>
 */
class StudentChargeFactory extends Factory
{
    protected $model = StudentCharge::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'academic_year_id' => AcademicYear::factory(), 'fee_type_id' => FeeType::factory(),
            'description' => 'Tuition · Term 1', 'amount' => 1500000, 'due_on' => '2026-09-05', 'original_due_on' => '2026-09-05'];
    }
}
