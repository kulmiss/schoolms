<?php

declare(strict_types=1);

namespace Modules\Quizzes\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Students\Models\Student;

/**
 * @extends Factory<QuizAttempt>
 */
class QuizAttemptFactory extends Factory
{
    protected $model = QuizAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['quiz_id' => Quiz::factory(), 'student_id' => Student::factory(), 'number' => 1, 'started_at' => '2026-10-20 07:00:00', 'due_at' => '2026-10-20 07:20:00', 'layout' => [], 'answers' => [], 'total' => 1];
    }
}
