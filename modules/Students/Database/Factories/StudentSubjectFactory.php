<?php

declare(strict_types=1);

namespace Modules\Students\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Subject;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;

/**
 * @extends Factory<StudentSubject>
 */
class StudentSubjectFactory extends Factory
{
    protected $model = StudentSubject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'subject_id' => Subject::factory(), 'academic_year_id' => AcademicYear::factory()];
    }
}
