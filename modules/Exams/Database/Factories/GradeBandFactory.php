<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Exams\Models\GradeBand;
use Modules\Exams\Models\GradingScale;

/**
 * @extends Factory<GradeBand>
 */
class GradeBandFactory extends Factory
{
    protected $model = GradeBand::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['grading_scale_id' => GradingScale::factory(), 'label' => 'A', 'min_percent' => '80.00', 'is_pass' => true, 'sort' => 10];
    }
}
