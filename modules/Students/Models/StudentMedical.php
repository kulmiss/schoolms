<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Students\Database\Factories\StudentMedicalFactory;

/**
 * Medical notes of a student. Texts are encrypted in the database.
 * Changes are logged by name only ("allergies changed"), never with the text.
 *
 * @property int $id
 * @property int $student_id
 * @property string|null $blood_group
 * @property string|null $allergies
 * @property string|null $conditions
 * @property string|null $medications
 * @property string|null $notes
 * @property bool $has_alert
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentMedicalFactory::class)]
class StudentMedical extends Model
{
    /** @use HasFactory<StudentMedicalFactory> */
    use BelongsToSchool, HasFactory;

    public const FIELDS = ['blood_group', 'allergies', 'conditions', 'medications', 'notes'];

    protected $table = 'student_medical';

    protected $fillable = ['school_id', 'student_id', 'blood_group', 'allergies', 'conditions', 'medications', 'notes', 'has_alert'];

    protected function casts(): array
    {
        return [
            'blood_group' => 'encrypted',
            'allergies' => 'encrypted',
            'conditions' => 'encrypted',
            'medications' => 'encrypted',
            'notes' => 'encrypted',
            'has_alert' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
