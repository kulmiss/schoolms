<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use App\Models\PlatformInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformInvoice>
 */
class PlatformInvoiceFactory extends Factory
{
    protected $model = PlatformInvoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'INV-2026-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'plan_id' => Plan::factory(),
            'plan_name' => 'Test plan',
            'region' => 'C',
            'period' => 'monthly',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'packs' => 0,
            'lines' => [['label' => 'Test plan', 'quantity' => 1, 'unit' => 2500, 'amount' => 2500]],
            'subtotal' => 2500,
            'tax_rate' => 0,
            'tax_name' => null,
            'tax' => 0,
            'total' => 2500,
            'currency' => 'USD',
            'seller' => ['name' => 'SchoolMS'],
            'buyer' => ['name' => 'A school'],
            'issued_on' => '2026-12-01',
            'due_on' => '2026-12-01',
            'status' => PlatformInvoice::UNPAID,
        ];
    }
}
