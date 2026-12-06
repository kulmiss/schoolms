<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One browser or phone of a person that may show push notifications. Not tied to a school:
 * the same phone gets the person's notifications of every school.
 *
 * @property int $id
 * @property int $user_id
 * @property string $endpoint_hash
 * @property string $endpoint
 * @property string $public_key
 * @property string $auth_token
 * @property string|null $user_agent
 */
class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'user_agent'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];
}
