<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\FeeInstalment;
use Modules\Fees\Models\FeeStructure;

/**
 * @extends Factory<FeeInstalment>
 */
class FeeInstalmentFactory extends Factory
{
    protected $model = FeeInstalment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['fee_structure_id' => FeeStructure::factory(), 'name' => 'Term 1', 'amount' => 1500000, 'due_on' => '2026-09-05', 'sort' => 0];
    }
}
