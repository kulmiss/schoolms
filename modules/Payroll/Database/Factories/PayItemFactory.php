<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\PayItem;

/**
 * @extends Factory<PayItem>
 */
class PayItemFactory extends Factory
{
    protected $model = PayItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => 'Housing', 'kind' => 'allowance', 'method' => 'fixed', 'value' => 500000, 'cap' => null, 'for_everyone' => false, 'active' => true, 'position' => 1];
    }
}
