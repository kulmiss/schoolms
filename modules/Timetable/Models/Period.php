<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Timetable\Database\Factories\PeriodFactory;

/**
 * A lesson time or a break in a bell schedule.
 *
 * @property int $id
 * @property string $ulid
 * @property int $bell_schedule_id
 * @property string $name
 * @property string $starts_at "HH:MM"
 * @property string $ends_at "HH:MM"
 * @property bool $is_break
 * @property-read BellSchedule|null $schedule
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PeriodFactory::class)]
class Period extends Model
{
    /** @use HasFactory<PeriodFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'bell_schedule_id', 'name', 'starts_at', 'ends_at', 'is_break'];

    protected function casts(): array
    {
        return ['is_break' => 'boolean'];
    }

    public function activityLabel(): ?string
    {
        return $this->name.' ('.$this->starts_at.'–'.$this->ends_at.')';
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['bell_schedule_id'];
    }

    /**
     * @return BelongsTo<BellSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BellSchedule::class, 'bell_schedule_id');
    }
}
