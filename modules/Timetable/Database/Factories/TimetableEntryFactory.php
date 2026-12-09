<?php

declare(strict_types=1);

namespace Modules\Timetable\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TimetableEntry;

/**
 * @extends Factory<TimetableEntry>
 */
class TimetableEntryFactory extends Factory
{
    protected $model = TimetableEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['academic_year_id' => AcademicYear::factory(), 'section_id' => Section::factory(), 'weekday' => 1, 'period_id' => Period::factory(), 'subject_id' => Subject::factory(), 'teacher_id' => null];
    }
}
