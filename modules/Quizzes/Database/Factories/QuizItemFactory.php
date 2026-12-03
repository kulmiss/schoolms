<?php

declare(strict_types=1);

namespace Modules\Quizzes\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizItem;

/**
 * @extends Factory<QuizItem>
 */
class QuizItemFactory extends Factory
{
    protected $model = QuizItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['quiz_id' => Quiz::factory(), 'position' => 1, 'kind' => 'truefalse', 'text' => 'The sun is a star.', 'choices' => null, 'answer' => true, 'points' => 1];
    }
}
