<?php

declare(strict_types=1);

namespace Modules\Exams\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Exams\Models\MarkSheet;
use Modules\Exams\Models\MarkSheetSave;

/**
 * @extends Factory<MarkSheetSave>
 */
class MarkSheetSaveFactory extends Factory
{
    protected $model = MarkSheetSave::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['mark_sheet_id' => MarkSheet::factory(), 'client_uuid' => fake()->uuid()];
    }
}
