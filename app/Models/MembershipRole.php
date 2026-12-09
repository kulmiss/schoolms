<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\MembershipRoleFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role given to a member, for all branches (branch_id null) or one branch.
 *
 * @property int $id
 * @property int $membership_id
 * @property int $role_id
 * @property int|null $branch_id
 * @property-read Role|null $role
 * @property-read Branch|null $branch
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class MembershipRole extends Model
{
    /** @use HasFactory<MembershipRoleFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'membership_id', 'role_id', 'branch_id'];

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
