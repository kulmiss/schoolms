<?php

declare(strict_types=1);

namespace Modules\Diary\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\Models\Membership;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Diary\Database\Factories\DiaryEntryFactory;

/**
 * What was taught in one lesson (D160).
 *
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property int $section_id
 * @property int|null $subject_id
 * @property Carbon $on_date
 * @property string|null $lesson
 * @property string $taught
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(DiaryEntryFactory::class)]
class DiaryEntry extends Model implements RecyclableModel
{
    /** @use HasFactory<DiaryEntryFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $fillable = ['school_id', 'membership_id', 'section_id', 'subject_id', 'on_date', 'lesson', 'taught'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class];
    }

    public function activityLabel(): ?string
    {
        return mb_substr($this->taught, 0, 60);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
