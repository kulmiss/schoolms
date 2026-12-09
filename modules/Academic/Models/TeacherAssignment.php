<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\TeacherAssignmentFactory;

/**
 * A teacher teaches a section (all subjects, or one subject).
 *
 * @property int $id
 * @property int $membership_id
 * @property int $section_id
 * @property int|null $subject_id
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(TeacherAssignmentFactory::class)]
class TeacherAssignment extends Model
{
    /** @use HasFactory<TeacherAssignmentFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'membership_id', 'section_id', 'subject_id'];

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
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
