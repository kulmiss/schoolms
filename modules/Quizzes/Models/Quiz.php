<?php

declare(strict_types=1);

namespace Modules\Quizzes\Models;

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
use Modules\Academic\Models\Subject;
use Modules\Quizzes\Database\Factories\QuizFactory;

/**
 * A quiz for one or more sections (D121): questions copied in, a time window, attempts.
 *
 * @property int $id
 * @property int $school_id
 * @property string $ulid
 * @property int $subject_id
 * @property string $title
 * @property string|null $instructions
 * @property Carbon $opens_at
 * @property Carbon $closes_at
 * @property int|null $minutes
 * @property int $attempts
 * @property bool $shuffle
 * @property int|null $created_by
 * @property-read Subject|null $subject
 * @property-read Collection<int, QuizItem> $items
 * @property-read Collection<int, QuizSection> $sections
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(QuizFactory::class)]
class Quiz extends Model implements RecyclableModel
{
    /** @use HasFactory<QuizFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'quizzes';

    protected $fillable = ['school_id', 'subject_id', 'title', 'instructions', 'opens_at', 'closes_at', 'minutes', 'attempts', 'shuffle', 'created_by'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'shuffle' => 'boolean'];
    }

    public function activityLabel(): ?string
    {
        return $this->title;
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return HasMany<QuizItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuizItem::class)->orderBy('position');
    }

    /** @return HasMany<QuizSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(QuizSection::class);
    }
}
