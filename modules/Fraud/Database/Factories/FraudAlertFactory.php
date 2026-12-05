<?php

declare(strict_types=1);

namespace Modules\Fraud\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fraud\Models\FraudAlert;

/**
 * @extends Factory<FraudAlert>
 */
class FraudAlertFactory extends Factory
{
    protected $model = FraudAlert::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'deletions', 'user_id' => null, 'user_name' => fake()->name(), 'label' => null, 'details' => ['count' => 10, 'limit' => 10]];
    }
}
