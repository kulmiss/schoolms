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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Exams\Database\Factories\MarkSheetFactory;

/**
 * One subject of one exam for one section, saved as a whole (with a version).
 *
 * @property int $id
 * @property string $ulid
 * @property int $exam_subject_id
 * @property int $section_id
 * @property int $version
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MarkSheetFactory::class)]
class MarkSheet extends Model
{
    /** @use HasFactory<MarkSheetFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'exam_subject_id', 'section_id', 'version', 'updated_by'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    /**
     * @return HasMany<Mark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(Mark::class);
    }
}
