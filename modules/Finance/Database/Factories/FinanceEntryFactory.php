<?php

declare(strict_types=1);

namespace Modules\Finance\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceEntry;

/**
 * @extends Factory<FinanceEntry>
 */
class FinanceEntryFactory extends Factory
{
    protected $model = FinanceEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'expense', 'category_id' => FinanceCategory::factory(), 'amount' => 1000, 'happened_on' => '2026-10-20', 'method' => 'cash'];
    }
}
