<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use App\Models\School;
use App\Models\User;
use Minishlink\WebPush\Subscription;
use Modules\Notifications\Models\PushSubscription;
use Modules\Notifications\Models\UserNotification;
use Throwable;

/** Push to every browser or phone the person turned it on for. Gone browsers are forgotten. */
final class PushDriver implements ChannelDriver
{
    public function __construct(
        private readonly WebPushFactory $factory,
    ) {}

    public function send(School $school, User $user, UserNotification $notification): Delivery
    {
        $subscriptions = PushSubscription::query()->where('user_id', $user->id)->get();

        if ($subscriptions->isEmpty()) {
            return Delivery::skipped('Push is not turned on.');
        }

        try {
            $push = $this->factory->make();
        } catch (Throwable $e) {
            return Delivery::failed('Push is not set up on the server: '.mb_substr($e->getMessage(), 0, 150));
        }

        $payload = (string) json_encode(['title' => $notification->title, 'body' => mb_substr($notification->body, 0, 300),
            'url' => $notification->url ?? '/notifications', 'tag' => $notification->ulid]);

        foreach ($subscriptions as $s) {
            $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'publicKey' => $s->public_key, 'authToken' => $s->auth_token]), $payload);
        }

        $sent = 0;
        $retry = false;

        foreach ($push->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } elseif ($report->isSubscriptionExpired()) {
                PushSubscription::query()->where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
            } else {
                $retry = true;
            }
        }

        return match (true) {
            $sent > 0 => Delivery::sent($sent.' device(s)'),
            $retry => Delivery::retry('The push service did not answer.'),
            default => Delivery::skipped('No device can receive push any more.'),
        };
    }
}
