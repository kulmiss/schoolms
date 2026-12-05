<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\WhatsNewPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsNewPost>
 */
class WhatsNewPostFactory extends Factory
{
    protected $model = WhatsNewPost::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => 'New: '.fake()->sentence(3), 'body' => fake()->sentence(), 'audience' => 'everyone', 'published_at' => now()];
    }
}
