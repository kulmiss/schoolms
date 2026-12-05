<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamType;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    protected $model = Exam::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['academic_year_id' => AcademicYear::factory(), 'term_id' => Term::factory(), 'exam_type_id' => ExamType::factory(), 'name' => 'Exam '.fake()->numberBetween(1, 999), 'weight_bp' => 10000, 'status' => 'draft'];
    }
}
