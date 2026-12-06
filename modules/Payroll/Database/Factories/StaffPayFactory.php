<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\StaffPay;

/**
 * @extends Factory<StaffPay>
 */
class StaffPayFactory extends Factory
{
    protected $model = StaffPay::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'basic' => 5000000, 'on_payroll' => true];
    }
}
