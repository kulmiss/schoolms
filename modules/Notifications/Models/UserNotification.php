<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Notifications\Database\Factories\UserNotificationFactory;

/**
 * What one person was told (the bell). Kept for every notification, whatever the channels.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $type
 * @property string $title
 * @property string $body
 * @property string|null $url
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(UserNotificationFactory::class)]
class UserNotification extends Model
{
    /** @use HasFactory<UserNotificationFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'user_notifications';

    protected $fillable = ['school_id', 'user_id', 'type', 'title', 'body', 'url', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
