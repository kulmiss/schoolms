<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\CreditEntry;
use Modules\Students\Models\Student;

/**
 * @extends Factory<CreditEntry>
 */
class CreditEntryFactory extends Factory
{
    protected $model = CreditEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'kind' => 'opening', 'amount' => 1000];
    }
}
