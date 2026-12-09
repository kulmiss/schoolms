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
use Modules\Academic\Models\Section;
use Modules\Exams\Database\Factories\PromotionItemFactory;
use Modules\Students\Models\Student;

/**
 * One student in a promotion run.
 *
 * @property int $id
 * @property string $ulid
 * @property int $promotion_run_id
 * @property int $student_id
 * @property int $from_section_id
 * @property string|null $average
 * @property int $failed
 * @property string|null $reason
 * @property string $suggestion promote|repeat|finish
 * @property string $decision promote|repeat|finish|leave
 * @property int|null $to_section_id
 * @property-read Student|null $student
 * @property-read Section|null $fromSection
 * @property-read Section|null $toSection
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PromotionItemFactory::class)]
class PromotionItem extends Model
{
    /** @use HasFactory<PromotionItemFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const DECISIONS = ['promote', 'repeat', 'finish', 'leave'];

    protected $fillable = ['school_id', 'promotion_run_id', 'student_id', 'from_section_id', 'average', 'failed', 'reason',
        'suggestion', 'decision', 'to_section_id'];

    protected function casts(): array
    {
        return ['failed' => 'integer'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function fromSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'from_section_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function toSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'to_section_id')->withTrashed();
    }
}
