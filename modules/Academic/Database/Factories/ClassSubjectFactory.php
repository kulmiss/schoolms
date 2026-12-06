<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;

/**
 * @extends Factory<ClassSubject>
 */
class ClassSubjectFactory extends Factory
{
    protected $model = ClassSubject::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['class_id' => SchoolClass::factory(), 'subject_id' => Subject::factory(), 'is_elective' => false, 'periods_per_week' => 4];
    }
}
