<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use App\Models\UpgradeRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpgradeRequest>
 */
class UpgradeRequestFactory extends Factory
{
    protected $model = UpgradeRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['plan_id' => Plan::factory(), 'period' => 'monthly', 'packs' => 0, 'message' => null, 'status' => UpgradeRequest::OPEN];
    }
}
