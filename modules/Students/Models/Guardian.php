<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\User;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Students\Database\Factories\GuardianFactory;

/**
 * A parent or other adult who looks after one or more students.
 *
 * @property int $id
 * @property string $ulid
 * @property string $first_name
 * @property string $last_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $occupation
 * @property string|null $national_id
 * @property int|null $user_id
 * @property-read User|null $user
 * @property-read Collection<int, StudentGuardian> $studentLinks
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(GuardianFactory::class)]
class Guardian extends Model
{
    /** @use HasFactory<GuardianFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    public const CONTACT_FIELDS = ['phone', 'email', 'address'];

    public const IDENTITY_FIELDS = ['national_id'];

    protected $fillable = ['school_id', 'first_name', 'last_name', 'phone', 'email', 'address', 'occupation', 'national_id', 'user_id'];

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function activityLabel(): ?string
    {
        return $this->fullName();
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['user_id'];
    }

    protected function activityMasksExtra(string $key): bool
    {
        return in_array($key, ['address', 'national_id'], true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<StudentGuardian, $this>
     */
    public function studentLinks(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }
}
