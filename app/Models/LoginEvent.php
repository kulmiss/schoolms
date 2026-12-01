<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Login history (platform-level: a person, not a school).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $method
 * @property string $result
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class LoginEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'method', 'result', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
