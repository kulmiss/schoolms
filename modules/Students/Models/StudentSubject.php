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
use Modules\Academic\Models\Subject;
use Modules\Students\Database\Factories\StudentSubjectFactory;

/**
 * An elective a student takes in one school year.
 *
 * @property int $id
 * @property int $student_id
 * @property int $subject_id
 * @property int $academic_year_id
 * @property-read Subject|null $subject
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentSubjectFactory::class)]
class StudentSubject extends Model
{
    /** @use HasFactory<StudentSubjectFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'student_id', 'subject_id', 'academic_year_id'];

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
