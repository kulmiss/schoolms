<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A school is the tenant. It is platform-level (it has no school_id itself).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property int|null $owner_id
 * @property int|null $plan_id
 * @property string|null $country
 * @property string $currency
 * @property string $timezone
 * @property string $locale
 * @property string $calendar
 * @property string $date_format
 * @property int $week_start
 * @property list<int>|null $weekend_days
 * @property string $status
 * @property bool $is_demo
 * @property Carbon|null $setup_completed_at
 * @property int|null $logo_file_id
 * @property string|null $brand_color "#RRGGBB" or null (default colour)
 * @property string|null $billing_period monthly | term | yearly; null = no end date
 * @property Carbon|null $plan_ends_on last paid day (null = no end)
 * @property int $plan_packs extra 500-student packs
 * @property int|null $plan_reminded last reminder sent for this end date (14, 7 or 1)
 * @property Carbon|null $billing_lapsed_at the grace ended and the school became read-only
 * @property Carbon|null $maintenance_at maintenance for this school is on since (D171)
 * @property string|null $maintenance_message
 * @property Carbon|null $maintenance_until
 * @property Carbon|null $delete_data_on a closed school's data is deleted on this day (D170)
 * @property bool $delete_warning_sent
 * @property Carbon|null $data_deleted_at
 */
class School extends Model
{
    /** @use HasFactory<SchoolFactory> */
    use HasFactory, HasPublicId, RecordsActivity, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_READ_ONLY = 'read_only';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'name', 'code', 'owner_id', 'plan_id', 'country', 'currency', 'timezone', 'locale',
        'calendar', 'date_format', 'week_start', 'weekend_days', 'status', 'is_demo', 'brand_color',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'integer',
            'weekend_days' => 'array',
            'is_demo' => 'boolean',
            'setup_completed_at' => 'datetime',
            'plan_ends_on' => 'date',
            'plan_packs' => 'integer',
            'plan_reminded' => 'integer',
            'billing_lapsed_at' => 'datetime',
            'maintenance_at' => 'datetime',
            'maintenance_until' => 'datetime',
            'delete_data_on' => 'date',
            'delete_warning_sent' => 'boolean',
            'data_deleted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** A school's own changes go to its own log. */
    protected function activitySchool(): ?School
    {
        return $this;
    }

    /**
     * The chain head changes with every log row; logging it would never end. The billing
     * reminder marker is bookkeeping, not a change anyone made.
     *
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['activity_seq', 'activity_head', 'plan_reminded'];
    }

    /**
     * People in this school. Read them inside this school's context (or a platform bypass).
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Branches of this school. Read them inside this school's context.
     *
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
