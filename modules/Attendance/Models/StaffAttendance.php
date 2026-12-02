<?php

declare(strict_types=1);

namespace Modules\Attendance\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Database\Factories\StaffAttendanceFactory;

/**
 * One staff member's day: when they checked in and out.
 *
 * @property int $id
 * @property int $membership_id
 * @property Carbon $on_date
 * @property Carbon $checked_in_at
 * @property Carbon|null $checked_out_at
 * @property string $method self|gate|office
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffAttendanceFactory::class)]
class StaffAttendance extends Model
{
    /** @use HasFactory<StaffAttendanceFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'staff_attendance';

    protected $fillable = ['school_id', 'membership_id', 'on_date', 'checked_in_at', 'checked_out_at', 'method'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class, 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
