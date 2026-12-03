<?php

declare(strict_types=1);

namespace Modules\Quizzes\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Subject;
use Modules\Quizzes\Models\QuizQuestion;

/**
 * @extends Factory<QuizQuestion>
 */
class QuizQuestionFactory extends Factory
{
    protected $model = QuizQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['subject_id' => Subject::factory(), 'kind' => 'truefalse', 'text' => 'The sun is a star.', 'choices' => null, 'answer' => true, 'points' => 1];
    }
}
