<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;

/**
 * @extends Factory<Substitution>
 */
class SubstitutionFactory extends Factory
{
    protected $model = Substitution::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['timetable_entry_id' => TimetableEntry::factory(), 'on_date' => '2026-09-07', 'substitute_id' => null];
    }
}
