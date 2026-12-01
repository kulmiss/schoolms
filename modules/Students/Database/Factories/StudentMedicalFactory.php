<?php

declare(strict_types=1);

namespace Modules\Students\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentMedical;

/**
 * @extends Factory<StudentMedical>
 */
class StudentMedicalFactory extends Factory
{
    protected $model = StudentMedical::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'allergies' => 'Peanuts', 'has_alert' => true];
    }
}
