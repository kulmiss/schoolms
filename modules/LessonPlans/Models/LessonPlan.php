<?php

declare(strict_types=1);

namespace Modules\LessonPlans\Models;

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
use Modules\LessonPlans\Database\Factories\LessonPlanFactory;

/**
 * A teacher's plan for one section, subject and week (D159).
 *
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property int $section_id
 * @property int $subject_id
 * @property Carbon $week_of
 * @property string $topic
 * @property string|null $objectives
 * @property string|null $activities
 * @property string|null $resources
 * @property string|null $assessment
 * @property string $status
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(LessonPlanFactory::class)]
class LessonPlan extends Model implements RecyclableModel
{
    /** @use HasFactory<LessonPlanFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const RETURNED = 'returned';

    protected $fillable = ['school_id', 'membership_id', 'section_id', 'subject_id', 'week_of', 'topic', 'objectives', 'activities', 'resources',
        'assessment', 'status', 'review_note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['week_of' => DateOnly::class, 'reviewed_at' => 'datetime'];
    }

    public function activityLabel(): ?string
    {
        return $this->topic;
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
