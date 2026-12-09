<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    protected $model = StoredFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disk' => 'local',
            'path' => 'schools/test/'.fake()->unique()->uuid().'.pdf',
            'purpose' => 'test',
            'original_name' => 'file.pdf',
            'mime' => 'application/pdf',
            'size' => 1000,
        ];
    }
}
