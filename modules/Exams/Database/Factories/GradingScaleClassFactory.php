<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\SchoolClass;
use Modules\Exams\Models\GradingScale;
use Modules\Exams\Models\GradingScaleClass;

/**
 * @extends Factory<GradingScaleClass>
 */
class GradingScaleClassFactory extends Factory
{
    protected $model = GradingScaleClass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['class_id' => SchoolClass::factory(), 'grading_scale_id' => GradingScale::factory()];
    }
}
