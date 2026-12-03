<?php

declare(strict_types=1);

namespace Modules\Notifications\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notifications\Models\NotificationDelivery;
use Modules\Notifications\Models\UserNotification;

/**
 * @extends Factory<NotificationDelivery>
 */
class NotificationDeliveryFactory extends Factory
{
    protected $model = NotificationDelivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['notification_id' => UserNotification::factory(), 'channel' => 'email', 'status' => 'waiting'];
    }
}
