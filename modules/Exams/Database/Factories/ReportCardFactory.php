<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\ReportCard;
use Modules\Students\Models\Student;

/**
 * @extends Factory<ReportCard>
 */
class ReportCardFactory extends Factory
{
    protected $model = ReportCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['academic_year_id' => AcademicYear::factory(), 'period' => ReportCard::YEAR, 'section_id' => Section::factory(),
            'student_id' => Student::factory(), 'status' => 'draft'];
    }
}
