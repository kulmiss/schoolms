<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Database\Factories\TermFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property-read AcademicYear|null $year
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(TermFactory::class)]
class Term extends Model
{
    /** @use HasFactory<TermFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'academic_year_id', 'name', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class];
    }

    /**
     * @return BelongsTo<AcademicYear, $this>
     */
    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id')->withTrashed();
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['academic_year_id'];
    }
}
