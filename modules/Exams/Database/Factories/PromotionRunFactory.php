<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Exams\Models\PromotionRun;

/**
 * @extends Factory<PromotionRun>
 */
class PromotionRunFactory extends Factory
{
    protected $model = PromotionRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['from_year_id' => AcademicYear::factory(), 'to_year_id' => AcademicYear::factory(), 'status' => 'draft'];
    }
}
