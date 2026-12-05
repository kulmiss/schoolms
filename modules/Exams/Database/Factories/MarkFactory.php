<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\MarkSheet;
use Modules\Students\Models\Student;

/**
 * @extends Factory<Mark>
 */
class MarkFactory extends Factory
{
    protected $model = Mark::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['mark_sheet_id' => MarkSheet::factory(), 'exam_subject_id' => ExamSubject::factory(), 'student_id' => Student::factory(), 'state' => 'scored', 'score' => '50.00'];
    }
}
