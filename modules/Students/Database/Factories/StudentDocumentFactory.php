<?php

declare(strict_types=1);

namespace Modules\Students\Database\Factories;

use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;

/**
 * @extends Factory<StudentDocument>
 */
class StudentDocumentFactory extends Factory
{
    protected $model = StudentDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'stored_file_id' => StoredFile::factory(), 'type' => 'birth_certificate', 'title' => 'Birth certificate'];
    }
}
