<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;

/**
 * @extends Factory<Period>
 */
class PeriodFactory extends Factory
{
    protected $model = Period::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['bell_schedule_id' => BellSchedule::factory(), 'name' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:40', 'is_break' => false];
    }
}
