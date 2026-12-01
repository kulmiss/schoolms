<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Setting;
use Database\Factories\Concerns\ForCurrentSchool;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    use ForCurrentSchool;

    public function definition(): array
    {
        return [
            'school_id' => $this->currentSchoolOrNew(),
            'key' => 'test.'.Str::lower(Str::random(10)),
            'value' => true,
        ];
    }
}
