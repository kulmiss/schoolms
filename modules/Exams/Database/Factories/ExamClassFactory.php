<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\SchoolClass;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;

/**
 * @extends Factory<ExamClass>
 */
class ExamClassFactory extends Factory
{
    protected $model = ExamClass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['exam_id' => Exam::factory(), 'class_id' => SchoolClass::factory()];
    }
}
