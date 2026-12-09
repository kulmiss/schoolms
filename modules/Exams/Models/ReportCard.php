<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Exams\Database\Factories\ReportCardFactory;
use Modules\Students\Models\Student;

/**
 * A student's report card for a term or a year.
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property int|null $term_id
 * @property string $period term ulid or "year"
 * @property int $section_id
 * @property int $student_id
 * @property string $status draft|approved|published
 * @property string|null $teacher_comment
 * @property string|null $principal_comment
 * @property array<string, mixed>|null $snapshot
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon|null $parents_told_at
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ReportCardFactory::class)]
class ReportCard extends Model
{
    /** @use HasFactory<ReportCardFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const YEAR = 'year';

    protected $fillable = ['school_id', 'academic_year_id', 'term_id', 'period', 'section_id', 'student_id', 'status', 'teacher_comment',
        'principal_comment', 'snapshot', 'approved_by', 'approved_at', 'published_by', 'published_at', 'parents_told_at'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'approved_at' => 'datetime', 'published_at' => 'datetime', 'parents_told_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
