<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\SiblingRule;

/**
 * @extends Factory<SiblingRule>
 */
class SiblingRuleFactory extends Factory
{
    protected $model = SiblingRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['second_bp' => 1000, 'third_bp' => 1500, 'fourth_bp' => 2000, 'fee_type_ids' => []];
    }
}
