<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Tenancy\CurrentSchool;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as VerifiesEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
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
 * @property string|null $password
 * @property string|null $pin_hash
 * @property string|null $google_id
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_slot
 * @property Carbon|null $whats_new_seen_at the newest "What's new" post this person has seen
 * @property Carbon|null $tour_seen_at when the person finished or closed the guided tour (Phase 9)
 * @property Carbon|null $app_installed_at when the person installed the app, as their device told us
 * @property Carbon|null $checklist_hidden_at when the person hid the "Getting started" list
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicId, Notifiable, VerifiesEmail;

    protected $fillable = ['name', 'email', 'phone', 'username', 'password', 'locale'];

    protected $hidden = [
        'password', 'remember_token', 'pin_hash', 'google_id',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_slot',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_slot' => 'integer',
            'whats_new_seen_at' => 'datetime',
            'tour_seen_at' => 'datetime',
            'app_installed_at' => 'datetime',
            'checklist_hidden_at' => 'datetime',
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

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isMemberOf(School $school): bool
    {
        return $this->activeMemberships()->contains('school_id', $school->id);
    }
}
