<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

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
use Modules\Timetable\Database\Factories\BellScheduleFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property list<int> $weekdays 0 = Sunday … 6 = Saturday
 * @property-read Collection<int, Period> $periods
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(BellScheduleFactory::class)]
class BellSchedule extends Model
{
    /** @use HasFactory<BellScheduleFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'name', 'weekdays'];

    protected function casts(): array
    {
        return ['weekdays' => 'array'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }

    /**
     * @return HasMany<Period, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(Period::class)->orderBy('starts_at')->orderBy('id');
    }
}
