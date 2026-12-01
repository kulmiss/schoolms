<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Links a person (user) to a school.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $status
 * @property Carbon|null $last_used_at
 * @property-read School|null $school
 * @property-read Collection<int, MembershipRole> $roleAssignments
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INVITED = 'invited';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['school_id', 'user_id', 'status', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /**
     * @return HasMany<MembershipRole, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(MembershipRole::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
