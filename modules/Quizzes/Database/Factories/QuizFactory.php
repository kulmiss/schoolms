<?php

declare(strict_types=1);

namespace Modules\Quizzes\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Subject;
use Modules\Quizzes\Models\Quiz;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    protected $model = Quiz::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'title' => 'Fractions check', 'opens_at' => '2026-10-20 06:00:00', 'closes_at' => '2026-10-27 18:00:00', 'minutes' => 20, 'attempts' => 1, 'shuffle' => true];
    }
}
