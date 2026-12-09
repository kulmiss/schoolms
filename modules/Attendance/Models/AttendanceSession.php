<?php

declare(strict_types=1);

namespace Modules\Attendance\Models;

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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Attendance\Database\Factories\AttendanceSessionFactory;

/**
 * Attendance of one section on one day (slot 0) or in one lesson (slot = the period's id).
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property int $section_id
 * @property Carbon $on_date
 * @property int $slot
 * @property int|null $timetable_entry_id
 * @property int|null $subject_id
 * @property int|null $taken_by
 * @property int|null $updated_by
 * @property string|null $client_uuid
 * @property int $version
 * @property Carbon|null $phone_saved_at set when a list saved offline arrived after its day (sent late)
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 * @property-read Membership|null $taker
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(AttendanceSessionFactory::class)]
class AttendanceSession extends Model
{
    /** @use HasFactory<AttendanceSessionFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'academic_year_id', 'section_id', 'on_date', 'slot', 'timetable_entry_id', 'subject_id', 'taken_by', 'updated_by', 'client_uuid', 'version', 'phone_saved_at'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class, 'slot' => 'integer', 'taken_by' => 'integer', 'updated_by' => 'integer', 'timetable_entry_id' => 'integer', 'version' => 'integer', 'phone_saved_at' => 'datetime'];
    }

    public function activityLabel(): ?string
    {
        $section = Section::query()->with('schoolClass')->find($this->section_id);

        return $this->on_date->toDateString().($section === null ? '' : ' · '.$section->label());
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['academic_year_id', 'timetable_entry_id', 'taken_by', 'updated_by', 'client_uuid', 'slot', 'version'];
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function taker(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'taken_by');
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
