<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Notifications\Database\Factories\NotificationDeliveryFactory;

/**
 * One notification on its way by push, email, SMS or WhatsApp (the outbox).
 *
 * @property int $id
 * @property int $school_id
 * @property int $notification_id
 * @property string $channel
 * @property string $status waiting|sent|failed|skipped
 * @property int $attempts
 * @property int $credits
 * @property string|null $note
 * @property Carbon|null $sent_at
 * @property-read UserNotification|null $notification
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NotificationDeliveryFactory::class)]
class NotificationDelivery extends Model
{
    /** @use HasFactory<NotificationDeliveryFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'notification_id', 'channel', 'status', 'attempts', 'credits', 'note', 'sent_at'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'credits' => 'integer', 'sent_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<UserNotification, $this>
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(UserNotification::class, 'notification_id');
    }
}
