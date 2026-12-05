<?php

declare(strict_types=1);

namespace Modules\Imports\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Imports\Models\ImportBatch;

/**
 * @extends Factory<ImportBatch>
 */
class ImportBatchFactory extends Factory
{
    protected $model = ImportBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['type' => 'students', 'file_name' => 'students.csv', 'rows' => ['lines' => [], 'rows' => []], 'created_by' => 1];
    }
}
