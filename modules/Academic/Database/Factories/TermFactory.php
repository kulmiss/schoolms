<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Term;

/**
 * @extends Factory<Term>
 */
class TermFactory extends Factory
{
    protected $model = Term::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['academic_year_id' => AcademicYear::factory(), 'name' => 'Term '.fake()->numberBetween(1, 3), 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-20'];
    }
}
