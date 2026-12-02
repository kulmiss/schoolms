<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Fees\Models\Refund;
use Modules\Students\Models\Student;

/**
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    protected $model = Refund::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'kind' => 'credit', 'amount' => 1000, 'reason' => 'Moved away', 'status' => 'waiting'];
    }
}
