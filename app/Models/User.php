<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Tenancy\CurrentSchool;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * One person = one account, across all schools (D11).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $username
 * @property string|null $locale
 * @property string|null $platform_role
 * @property Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicId, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'username', 'password', 'locale'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Active memberships in ALL schools. Platform-level read: this is the only
     * place a user's schools are listed across tenants.
     *
     * @return Collection<int, Membership>
     */
    public function activeMemberships(): Collection
    {
        return app(CurrentSchool::class)->bypass(
            fn (): Collection => Membership::query()
                ->with('school')
                ->where('user_id', $this->id)
                ->where('status', Membership::STATUS_ACTIVE)
                ->whereHas('school', fn ($q) => $q->where('status', '!=', School::STATUS_CLOSED))
                ->get(),
        );
    }

    public function isMemberOf(School $school): bool
    {
        return $this->activeMemberships()->contains('school_id', $school->id);
    }
}
