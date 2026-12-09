<?php

declare(strict_types=1);

namespace Modules\Notifications;

use App\Models\School;
use App\Models\User;
use App\Notify\Channel;
use Illuminate\Support\Facades\DB;
use Modules\Notifications\Channels\ChannelDriver;
use Modules\Notifications\Channels\Delivery;
use Modules\Notifications\Channels\MailDriver;
use Modules\Notifications\Channels\PushDriver;
use Modules\Notifications\Channels\TwilioDriver;
use Modules\Notifications\Models\NotificationDelivery;
use Modules\Notifications\Models\UserNotification;

/**
 * Sends what waits, a little at a time (every minute): emails within the hourly limit, SMS and
 * WhatsApp only with credits or the school's own account (D119). Demo schools and local work
 * never send anything (the delivery is marked "not sent"). A failure is tried 3 times.
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly Credits $credits,
    ) {}

    /** @return array<string, int> channel => deliveries handled */
    public function run(): array
    {
        $this->recover();
        $done = [];

        foreach ([Channel::PUSH, Channel::EMAIL, Channel::SMS, Channel::WHATSAPP] as $channel) {
            $limit = (int) config('schoolms.notifications.batch');

            if ($channel === Channel::EMAIL) {
                $limit = min($limit, $this->emailsLeftThisHour());
            }

            $done[$channel] = $limit <= 0 ? 0 : $this->channel($channel, $limit);
        }

        return $done;
    }

    private function channel(string $channel, int $limit): int
    {
        $ids = NotificationDelivery::query()->withoutGlobalScopes()->where('status', 'waiting')->where('channel', $channel)
            ->orderBy('id')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            $this->one((int) $id, $channel);
        }

        return $ids->count();
    }

    private function one(int $id, string $channel): void
    {
        // Claim it first, so two runs never send the same message twice.
        $claimed = NotificationDelivery::query()->withoutGlobalScopes()->whereKey($id)->where('status', 'waiting')
            ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $delivery = NotificationDelivery::query()->withoutGlobalScopes()->findOrFail($id);
        $notification = UserNotification::query()->withoutGlobalScopes()->find($delivery->notification_id);
        $school = School::query()->find($delivery->school_id);
        $user = $notification === null ? null : User::query()->find($notification->user_id);

        if ($notification === null || $school === null || $user === null) {
            $this->finish($delivery, Delivery::skipped('Nothing to send any more.'));

            return;
        }

        // The demo and test servers never send anything (brief).
        if ($school->is_demo || (bool) config('schoolms.notifications.fake')) {
            $this->finish($delivery, Delivery::skipped($school->is_demo ? 'Not sent: demo school.' : 'Not sent: test server.'));

            return;
        }

        $paid = in_array($channel, Channel::PAID, true) && ! TwilioDriver::ownAccount($school, $channel === Channel::WHATSAPP);

        if ($paid) {
            $cost = $channel === Channel::SMS ? Credits::smsParts(TwilioDriver::text($notification)) : 1;
            $paidFor = DB::transaction(function () use ($delivery, $cost): bool {
                if (! $this->credits->spend($delivery, $cost)) {
                    return false;
                }

                $delivery->update(['credits' => $cost]);

                return true;
            });

            if (! $paidFor) {
                $this->finish($delivery, Delivery::skipped('No credits left.'));

                return;
            }
        }

        $result = $this->driver($channel)->send($school, $user, $notification);
        $this->finish($delivery, $result);
    }

    private function finish(NotificationDelivery $delivery, Delivery $result): void
    {
        DB::transaction(function () use ($delivery, $result): void {
            $again = $result->status === 'retry' && $delivery->attempts < self::MAX_ATTEMPTS;
            $status = match (true) {
                $again => 'waiting',
                $result->status === 'retry' => 'failed',
                default => $result->status,
            };

            // Credits come back for anything that did not go out; a new try pays again.
            if ($status !== 'sent') {
                $this->credits->giveBack($delivery);
            }

            $delivery->update(['status' => $status, 'note' => $result->note, 'sent_at' => $status === 'sent' ? now() : null,
                'credits' => $status === 'sent' ? $delivery->credits : 0]);
        });
    }

    private function driver(string $channel): ChannelDriver
    {
        return match ($channel) {
            Channel::EMAIL => app(MailDriver::class),
            Channel::PUSH => app(PushDriver::class),
            Channel::SMS => new TwilioDriver(false),
            default => new TwilioDriver(true),
        };
    }

    /**
     * A run that stopped half-way (server restart) leaves deliveries "sending": after 30 minutes
     * they wait again (or fail after the last try).
     */
    private function recover(): void
    {
        $stuck = NotificationDelivery::query()->withoutGlobalScopes()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(30))->get();

        foreach ($stuck as $delivery) {
            DB::transaction(function () use ($delivery): void {
                $this->credits->giveBack($delivery);
                $last = $delivery->attempts >= self::MAX_ATTEMPTS;
                $delivery->update(['status' => $last ? 'failed' : 'waiting', 'credits' => 0, 'note' => 'Stopped while sending.']);
            });
        }
    }

    private function emailsLeftThisHour(): int
    {
        $sent = NotificationDelivery::query()->withoutGlobalScopes()->where('channel', Channel::EMAIL)->where('status', 'sent')
            ->where('sent_at', '>=', now()->subHour())->count();

        return max(0, (int) config('schoolms.notifications.email_per_hour') - $sent);
    }
}
