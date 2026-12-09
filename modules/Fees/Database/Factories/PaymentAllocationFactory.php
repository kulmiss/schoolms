<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\StudentCharge;

/**
 * @extends Factory<PaymentAllocation>
 */
class PaymentAllocationFactory extends Factory
{
    protected $model = PaymentAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['payment_id' => Payment::factory(), 'student_charge_id' => StudentCharge::factory(), 'amount' => 100000];
    }
}
