<?php

declare(strict_types=1);

namespace Modules\Calendar\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Calendar\Models\Event;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => fake()->sentence(3), 'starts_on' => '2026-11-14', 'ends_on' => '2026-11-14', 'audience' => 'everyone'];
    }
}
