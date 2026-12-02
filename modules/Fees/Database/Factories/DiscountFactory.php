<?php

declare(strict_types=1);

namespace Modules\Fees\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\Discount;
use Modules\Students\Models\Student;

/**
 * @extends Factory<Discount>
 */
class DiscountFactory extends Factory
{
    protected $model = Discount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'academic_year_id' => AcademicYear::factory(), 'name' => 'Bursary', 'kind' => 'percent',
            'value' => 5000, 'fee_type_ids' => [], 'reason' => 'Need'];
    }
}
