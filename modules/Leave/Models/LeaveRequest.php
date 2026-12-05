<?php

declare(strict_types=1);

namespace Modules\Leave\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Leave\Database\Factories\LeaveRequestFactory;

/**
 * One staff member's leave request (D157–D158).
 *
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property int $leave_type_id
 * @property int $academic_year_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int $days
 * @property string|null $reason
 * @property string $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property-read LeaveType|null $type
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(LeaveRequestFactory::class)]
class LeaveRequest extends Model
{
    /** @use HasFactory<LeaveRequestFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['school_id', 'membership_id', 'leave_type_id', 'academic_year_id', 'starts_on', 'ends_on', 'days', 'reason', 'status',
        'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
