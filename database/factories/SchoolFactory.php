<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<School>
 */
class SchoolFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company().' School',
            'code' => Str::upper(Str::random(8)),
            'country' => 'KE',
            'currency' => 'KES',
            'timezone' => 'Africa/Nairobi',
            'locale' => 'en',
            'calendar' => 'gregorian',
            'date_format' => 'DD/MM/YYYY',
            'week_start' => 1,
            'weekend_days' => [6, 0],
            'status' => School::STATUS_ACTIVE,
            'is_demo' => false,
        ];
    }
}
