<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\PayItem;
use Modules\Payroll\Models\StaffPay;
use Modules\Payroll\Models\StaffPayItem;

/**
 * @extends Factory<StaffPayItem>
 */
class StaffPayItemFactory extends Factory
{
    protected $model = StaffPayItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['staff_pay_id' => StaffPay::factory(), 'pay_item_id' => PayItem::factory(), 'value' => null, 'excluded' => false];
    }
}
