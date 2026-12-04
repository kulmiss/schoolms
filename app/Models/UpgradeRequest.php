<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\UpgradeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A school owner asks for a plan (brief: "Upgrade request" form → Super Admin + Telegram).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int|null $user_id
 * @property int $plan_id
 * @property string $period
 * @property int $packs
 * @property string|null $message
 * @property string $status
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property Carbon|null $created_at
 * @property-read Plan|null $plan
 * @property-read User|null $user
 * @property-read School|null $school
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class UpgradeRequest extends Model
{
    /** @use HasFactory<UpgradeRequestFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const OPEN = 'open';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    protected $fillable = ['school_id', 'user_id', 'plan_id', 'period', 'packs', 'message', 'status', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['packs' => 'integer', 'handled_at' => 'datetime'];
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
