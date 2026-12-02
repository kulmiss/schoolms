<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Term;
use Modules\Exams\Database\Factories\ExamFactory;

/**
 * An exam in a term (D79): its weight in the term result, its classes and subjects.
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property int $term_id
 * @property int $exam_type_id
 * @property string $name
 * @property int $weight_bp hundredths of a percent (1500 = 15%)
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string $status draft|open|closed|published
 * @property Carbon|null $published_at
 * @property int|null $published_by
 * @property-read Term|null $term
 * @property-read ExamType|null $type
 * @property-read Collection<int, ExamClass> $classes
 * @property-read Collection<int, ExamSubject> $subjects
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ExamFactory::class)]
class Exam extends Model implements RecyclableModel
{
    /** @use HasFactory<ExamFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const STATUSES = ['draft', 'open', 'closed', 'published'];

    protected $fillable = ['school_id', 'academic_year_id', 'term_id', 'exam_type_id', 'name', 'weight_bp', 'starts_on', 'ends_on', 'status', 'published_at', 'published_by'];

    protected function casts(): array
    {
        return ['weight_bp' => 'integer', 'starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'published_at' => 'datetime', 'published_by' => 'integer'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<ExamType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ExamType::class, 'exam_type_id');
    }

    /**
     * @return HasMany<ExamClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(ExamClass::class);
    }

    /**
     * @return HasMany<ExamSubject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(ExamSubject::class);
    }
}
