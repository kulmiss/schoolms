<?php

declare(strict_types=1);

namespace Modules\Staff\Database\Factories;

use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Staff\Models\StaffDocument;
use Modules\Staff\Models\StaffProfile;

/**
 * @extends Factory<StaffDocument>
 */
class StaffDocumentFactory extends Factory
{
    protected $model = StaffDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['staff_profile_id' => StaffProfile::factory(), 'stored_file_id' => StoredFile::factory(), 'type' => 'contract', 'title' => 'Contract'];
    }
}
