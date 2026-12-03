<?php

declare(strict_types=1);

namespace Modules\Notices\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notices\Models\NoticeGroup;

/**
 * @extends Factory<NoticeGroup>
 */
class NoticeGroupFactory extends Factory
{
    protected $model = NoticeGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true)];
    }
}
