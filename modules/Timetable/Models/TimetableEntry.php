<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Timetable\Database\Factories\TimetableEntryFactory;

/**
 * One weekly lesson.
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property int $section_id
 * @property int $weekday
 * @property int $period_id
 * @property int $subject_id
 * @property int|null $teacher_id
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 * @property-read Period|null $period
 * @property-read Membership|null $teacher
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(TimetableEntryFactory::class)]
class TimetableEntry extends Model
{
    /** @use HasFactory<TimetableEntryFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'academic_year_id', 'section_id', 'weekday', 'period_id', 'subject_id', 'teacher_id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function activityType(): string
    {
        return 'lesson';
    }

    public function activityLabel(): ?string
    {
        $this->loadMissing(['section.schoolClass', 'subject', 'period']);

        return trim($this->section?->label().' · '.$this->subject?->name.' · '.$this->period?->name);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'teacher_id');
    }
}
