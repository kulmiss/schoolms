<?php

declare(strict_types=1);

namespace Modules\Quizzes\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizSection;

/**
 * @extends Factory<QuizSection>
 */
class QuizSectionFactory extends Factory
{
    protected $model = QuizSection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['quiz_id' => Quiz::factory(), 'section_id' => Section::factory()];
    }
}
