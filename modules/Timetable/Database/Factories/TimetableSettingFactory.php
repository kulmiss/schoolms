<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Timetable\Models\TimetableSetting;

/**
 * @extends Factory<TimetableSetting>
 */
class TimetableSettingFactory extends Factory
{
    protected $model = TimetableSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['teacher_max_per_day' => 6, 'teacher_max_per_week' => 30];
    }
}
