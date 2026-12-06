<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Notifications\Database\Factories\NotificationPreferenceFactory;

/**
 * What one person chose for one kind of notification and one channel.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $channel
 * @property bool $enabled
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NotificationPreferenceFactory::class)]
class NotificationPreference extends Model
{
    /** @use HasFactory<NotificationPreferenceFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'user_id', 'type', 'channel', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
