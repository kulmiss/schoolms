<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\ExamTermWeight;

/**
 * @extends Factory<ExamTermWeight>
 */
class ExamTermWeightFactory extends Factory
{
    protected $model = ExamTermWeight::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['term_id' => Term::factory(), 'weight_bp' => 5000];
    }
}
