<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\MarkChangeRequest;
use Modules\Students\Models\Student;

/**
 * @extends Factory<MarkChangeRequest>
 */
class MarkChangeRequestFactory extends Factory
{
    protected $model = MarkChangeRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['exam_subject_id' => ExamSubject::factory(), 'section_id' => Section::factory(), 'student_id' => Student::factory(),
            'new_state' => 'scored', 'new_score' => '50.00', 'reason' => 'Marked wrongly', 'status' => 'pending'];
    }
}
