<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\MarkSheet;

/**
 * @extends Factory<MarkSheet>
 */
class MarkSheetFactory extends Factory
{
    protected $model = MarkSheet::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['exam_subject_id' => ExamSubject::factory(), 'section_id' => Section::factory(), 'version' => 1];
    }
}
