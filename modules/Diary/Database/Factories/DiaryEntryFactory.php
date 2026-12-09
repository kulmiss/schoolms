<?php

declare(strict_types=1);

namespace Modules\Diary\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\Section;
use Modules\Diary\Models\DiaryEntry;

/**
 * @extends Factory<DiaryEntry>
 */
class DiaryEntryFactory extends Factory
{
    protected $model = DiaryEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'section_id' => Section::factory(), 'on_date' => '2026-10-20', 'taught' => 'Fractions: halves and quarters.'];
    }
}
