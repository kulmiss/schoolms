<?php

declare(strict_types=1);

namespace Modules\Homework\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Homework\Models\Homework;

/**
 * @extends Factory<Homework>
 */
class HomeworkFactory extends Factory
{
    protected $model = Homework::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['section_id' => Section::factory(), 'title' => 'Page 4', 'set_on' => '2026-10-20', 'due_on' => '2026-10-22'];
    }
}
