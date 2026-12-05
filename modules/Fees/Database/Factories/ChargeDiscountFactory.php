<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\StudentCharge;

/**
 * @extends Factory<ChargeDiscount>
 */
class ChargeDiscountFactory extends Factory
{
    protected $model = ChargeDiscount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_charge_id' => StudentCharge::factory(), 'discount_id' => null, 'amount' => 1000];
    }
}
