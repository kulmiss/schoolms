<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Section;
use Modules\Exams\Database\Factories\MarkChangeRequestFactory;
use Modules\Students\Models\Student;

/**
 * A request to change a published mark; the principal approves or refuses it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $exam_subject_id
 * @property int $section_id
 * @property int $student_id
 * @property string|null $old_state
 * @property string|null $old_score
 * @property string|null $old_word
 * @property string|null $new_state null = remove the mark
 * @property string|null $new_score
 * @property string|null $new_word
 * @property string $reason
 * @property string $status pending|approved|refused
 * @property bool $is_big
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property-read ExamSubject|null $examSubject
 * @property-read Section|null $section
 * @property-read Student|null $student
 * @property-read Membership|null $requester
 * @property-read Membership|null $decider
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MarkChangeRequestFactory::class)]
class MarkChangeRequest extends Model
{
    /** @use HasFactory<MarkChangeRequestFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'exam_subject_id', 'section_id', 'student_id', 'old_state', 'old_score', 'old_word',
        'new_state', 'new_score', 'new_word', 'reason', 'status', 'is_big', 'requested_by', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['is_big' => 'boolean', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ExamSubject, $this>
     */
    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'requested_by')->withTrashed();
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'decided_by')->withTrashed();
    }
}
