<?php

declare(strict_types=1);

namespace Modules\LessonPlans\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\LessonPlans\Models\LessonPlan;

/**
 * @extends Factory<LessonPlan>
 */
class LessonPlanFactory extends Factory
{
    protected $model = LessonPlan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'section_id' => Section::factory(), 'subject_id' => Subject::factory(),
            'week_of' => '2026-10-19', 'topic' => 'Fractions', 'status' => LessonPlan::DRAFT];
    }
}
