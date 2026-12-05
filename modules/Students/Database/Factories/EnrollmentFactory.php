<?php

declare(strict_types=1);

namespace Modules\Students\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'academic_year_id' => AcademicYear::factory(), 'section_id' => Section::factory(), 'starts_on' => '2026-09-01'];
    }
}
