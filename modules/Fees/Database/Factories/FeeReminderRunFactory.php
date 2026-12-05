<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\FeeReminderRun;

/**
 * @extends Factory<FeeReminderRun>
 */
class FeeReminderRunFactory extends Factory
{
    protected $model = FeeReminderRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['day' => '2026-10-20', 'students' => 0, 'parents' => 0];
    }
}
