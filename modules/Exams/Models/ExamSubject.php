<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Subject;
use Modules\Exams\Database\Factories\ExamSubjectFactory;

/**
 * One subject of one class in an exam, with its maximum marks.
 *
 * @property int $id
 * @property string $ulid
 * @property int $exam_id
 * @property int $class_id
 * @property int $subject_id
 * @property int $max_marks
 * @property Carbon|null $sits_on exam timetable: the day
 * @property string|null $starts_at "HH:MM"
 * @property string|null $ends_at "HH:MM"
 * @property-read Subject|null $subject
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ExamSubjectFactory::class)]
class ExamSubject extends Model
{
    /** @use HasFactory<ExamSubjectFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'exam_id', 'class_id', 'subject_id', 'max_marks', 'sits_on', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['max_marks' => 'integer', 'sits_on' => DateOnly::class];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }
}
