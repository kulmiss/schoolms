<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An invitation to join a school (link by email, or a code by SMS / on paper).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $role_key
 * @property string $token_hash
 * @property string $code_hash
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property int|null $accepted_user_id
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, SoftDeletes;

    public const VALID_DAYS = 7;

    protected $fillable = [
        'school_id', 'name', 'email', 'phone', 'role_key', 'token_hash', 'code_hash',
        'invited_by', 'expires_at', 'accepted_at', 'accepted_user_id',
    ];

    protected $hidden = ['token_hash', 'code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashSecret(string $secret): string
    {
        return hash_hmac('sha256', strtoupper(trim($secret)), (string) config('app.key'));
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }
}
