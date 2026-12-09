<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Exams\Database\Factories\GradingScaleFactory;

/**
 * A grading scale (D82): "marks" turns a percent into a band; "words" lets the teacher pick a band.
 *
 * @property int $id
 * @property string $ulid
 * @property string|null $key standard / words (built in) or null
 * @property string $name
 * @property string $kind marks|words
 * @property-read Collection<int, GradeBand> $bands
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(GradingScaleFactory::class)]
class GradingScale extends Model
{
    /** @use HasFactory<GradingScaleFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    public const KINDS = ['marks', 'words'];

    protected $fillable = ['school_id', 'key', 'name', 'kind'];

    public function activityLabel(): ?string
    {
        return $this->name;
    }

    public function isBuiltIn(): bool
    {
        return $this->key !== null;
    }

    public function usesWords(): bool
    {
        return $this->kind === 'words';
    }

    /**
     * @return HasMany<GradeBand, $this>
     */
    public function bands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderBy('sort')->orderBy('id');
    }
}
