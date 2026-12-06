<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\CashierClosing;

/**
 * @extends Factory<CashierClosing>
 */
class CashierClosingFactory extends Factory
{
    protected $model = CashierClosing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'day' => '2026-10-20', 'receipts' => 0, 'expected_cash' => 0, 'counted_cash' => 0,
            'difference' => 0, 'bank' => 0, 'mobile' => 0, 'cash_out' => 0, 'closed_at' => now()];
    }
}
