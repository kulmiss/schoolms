<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Students\Database\Factories\StudentGuardianFactory;

/**
 * Link between a student and a guardian. Logged explicitly (student.guardian_*).
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $guardian_id
 * @property string $relation
 * @property bool $is_primary
 * @property bool $is_emergency
 * @property bool $can_pick_up
 * @property-read Student|null $student
 * @property-read Guardian|null $guardian
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentGuardianFactory::class)]
class StudentGuardian extends Model
{
    /** @use HasFactory<StudentGuardianFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const RELATIONS = ['mother', 'father', 'guardian', 'grandparent', 'sibling', 'other'];

    protected $table = 'student_guardian';

    protected $fillable = ['school_id', 'student_id', 'guardian_id', 'relation', 'is_primary', 'is_emergency', 'can_pick_up'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'is_emergency' => 'boolean', 'can_pick_up' => 'boolean'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
