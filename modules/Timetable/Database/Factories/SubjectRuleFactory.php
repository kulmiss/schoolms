<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Modules\Timetable\Models\SubjectRule;

/**
 * @extends Factory<SubjectRule>
 */
class SubjectRuleFactory extends Factory
{
    protected $model = SubjectRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['class_id' => SchoolClass::factory(), 'subject_id' => Subject::factory(), 'doubles' => 1];
    }
}
