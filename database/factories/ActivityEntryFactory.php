<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ActivityEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityEntry>
 */
class ActivityEntryFactory extends Factory
{
    protected $model = ActivityEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'action' => 'test.happened',
            'subject_type' => 'test',
            'subject_id' => fake()->bothify('????####'),
            'subject_label' => fake()->words(2, true),
            'changes' => ['note' => ['new' => fake()->sentence()]],
        ];
    }
}
