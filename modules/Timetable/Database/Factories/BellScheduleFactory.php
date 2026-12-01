<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Timetable\Models\BellSchedule;

/**
 * @extends Factory<BellSchedule>
 */
class BellScheduleFactory extends Factory
{
    protected $model = BellSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => 'Normal day', 'weekdays' => [1, 2, 3, 4, 5]];
    }
}
