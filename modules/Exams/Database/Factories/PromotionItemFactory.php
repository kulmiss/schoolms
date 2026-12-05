<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\PromotionItem;
use Modules\Exams\Models\PromotionRun;
use Modules\Students\Models\Student;

/**
 * @extends Factory<PromotionItem>
 */
class PromotionItemFactory extends Factory
{
    protected $model = PromotionItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['promotion_run_id' => PromotionRun::factory(), 'student_id' => Student::factory(), 'from_section_id' => Section::factory(),
            'suggestion' => 'promote', 'decision' => 'promote'];
    }
}
