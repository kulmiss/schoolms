<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\RecordsActivity;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Timetable\Database\Factories\TeacherUnavailabilityFactory;

/**
 * A time a teacher cannot teach.
 *
 * @property int $id
 * @property int $membership_id
 * @property int $weekday
 * @property int|null $period_id null = the whole day
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(TeacherUnavailabilityFactory::class)]
class TeacherUnavailability extends Model
{
    /** @use HasFactory<TeacherUnavailabilityFactory> */
    use BelongsToSchool, HasFactory, RecordsActivity;

    protected $table = 'teacher_unavailability';

    protected $fillable = ['school_id', 'membership_id', 'weekday', 'period_id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
