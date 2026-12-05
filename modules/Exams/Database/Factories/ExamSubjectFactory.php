<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;

/**
 * @extends Factory<ExamSubject>
 */
class ExamSubjectFactory extends Factory
{
    protected $model = ExamSubject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['exam_id' => Exam::factory(), 'class_id' => SchoolClass::factory(), 'subject_id' => Subject::factory(), 'max_marks' => 100];
    }
}
