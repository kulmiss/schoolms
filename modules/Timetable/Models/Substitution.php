<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Timetable\Database\Factories\SubstitutionFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property int $timetable_entry_id
 * @property Carbon $on_date
 * @property int|null $substitute_id null = the lesson does not take place
 * @property string|null $note
 * @property int|null $created_by
 * @property-read TimetableEntry|null $entry
 * @property-read Membership|null $substitute
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SubstitutionFactory::class)]
class Substitution extends Model
{
    /** @use HasFactory<SubstitutionFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'timetable_entry_id', 'on_date', 'substitute_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class, 'created_by' => 'integer'];
    }

    public function activityLabel(): ?string
    {
        $entry = TimetableEntry::query()->find($this->timetable_entry_id);

        return $this->on_date->toDateString().($entry === null ? '' : ' · '.$entry->activityLabel());
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['timetable_entry_id', 'created_by'];
    }

    /**
     * @return BelongsTo<TimetableEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(TimetableEntry::class, 'timetable_entry_id');
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'substitute_id');
    }
}
