<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Casts\DateOnly;
use App\Models\Branch;
use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Students\Database\Factories\EnrollmentFactory;

/**
 * A student in a section for (part of) a school year. ends_on = null: still there.
 * Logged explicitly by Enrollments (student.enrolled / student.moved).
 *
 * @property int $id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $section_id
 * @property int|null $branch_id
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property-read Student|null $student
 * @property-read AcademicYear|null $year
 * @property-read Section|null $section
 * @property-read Branch|null $branch
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(EnrollmentFactory::class)]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'student_id', 'academic_year_id', 'section_id', 'branch_id', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
