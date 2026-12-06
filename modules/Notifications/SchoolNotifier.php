<?php

declare(strict_types=1);

namespace Modules\Notifications;

use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Notify\Channel;
use App\Notify\Message;
use App\Notify\NotificationTypes;
use App\Notify\Notifier;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Notifications\Models\PushSubscription;

/**
 * Writes a notification for each person (the bell) and puts the push, email, SMS and WhatsApp
 * copies in the outbox, as each person chose. Sending happens a little at a time
 * (notifications:send), so a big school never waits on it. Only active members of the
 * current school are told.
 */
final class SchoolNotifier implements Notifier
{
    private const CHUNK = 500;

    public function __construct(
        private readonly NotificationTypes $types,
        private readonly Preferences $preferences,
        private readonly CurrentSchool $context,
    ) {}

    public function send(string $type, array $userIds, Message $message): int
    {
        $kind = $this->types->get($type);
        $school = $this->context->idOrFail();
        $members = Membership::query()->where('status', Membership::STATUS_ACTIVE)->whereIn('user_id', array_values(array_unique($userIds)))
            ->pluck('user_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();

        if ($members === [] || ! $this->preferences->isOn($kind)) {
            return 0;
        }

        $count = 0;

        $schoolLocale = (string) (School::query()->whereKey($school)->value('locale') ?? config('app.locale'));
        /** @var array<string, array{title: string, body: string}> $texts */
        $texts = [];

        foreach (array_chunk($members, self::CHUNK) as $chunk) {
            $channels = $this->preferences->channelsFor($kind, $chunk);
            $reach = $this->reach($chunk);
            $locales = User::query()->whereIn('id', $chunk)->pluck('locale', 'id');

            DB::transaction(function () use ($chunk, $channels, $reach, $kind, $message, $school, $locales, $schoolLocale, &$texts, &$count): void {
                $now = now()->format('Y-m-d H:i:s');
                $rows = [];
                $ulids = [];

                foreach ($chunk as $userId) {
                    $ulid = strtolower((string) Str::ulid());
                    $ulids[$ulid] = $userId;
                    // Each person reads it in their own language (else the school's).
                    $locale = (string) ($locales[$userId] ?? $schoolLocale);
                    $text = $texts[$locale] ??= $message->render($locale);
                    $rows[] = ['school_id' => $school, 'ulid' => $ulid, 'user_id' => $userId, 'type' => $kind->key, 'title' => $text['title'],
                        'body' => $text['body'], 'url' => $message->url, 'created_at' => $now, 'updated_at' => $now];
                }

                DB::table('user_notifications')->insert($rows);
                $ids = DB::table('user_notifications')->whereIn('ulid', array_keys($ulids))->pluck('id', 'ulid');
                $deliveries = [];

                foreach ($ids as $ulid => $id) {
                    $userId = $ulids[(string) $ulid];

                    foreach ($channels[$userId] ?? [] as $channel) {
                        // Only where the person can be reached: an email address, a phone, a browser for push.
                        if ($channel !== Channel::APP && ($reach[$userId][$channel] ?? false)) {
                            $deliveries[] = ['school_id' => $school, 'notification_id' => $id, 'channel' => $channel, 'status' => 'waiting',
                                'attempts' => 0, 'credits' => 0, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                }

                foreach (array_chunk($deliveries, self::CHUNK) as $part) {
                    DB::table('notification_deliveries')->insert($part);
                }

                $count += count($rows);
            });
        }

        return $count;
    }

    /**
     * How each person can be reached outside the app.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, bool>>
     */
    private function reach(array $userIds): array
    {
        $users = User::query()->whereIn('id', $userIds)->get(['id', 'email', 'phone', 'email_verified_at'])->keyBy('id');
        $push = PushSubscription::query()->whereIn('user_id', $userIds)->distinct()->pluck('user_id')->map(fn ($id): int => (int) $id)->flip();
        $reach = [];

        foreach ($userIds as $id) {
            $user = $users->get($id);
            $phone = $user !== null && Phone::e164($user->phone) !== null;
            $reach[$id] = [Channel::PUSH => $push->has($id), Channel::EMAIL => $user !== null && $user->email !== null && $user->email_verified_at !== null,
                Channel::SMS => $phone, Channel::WHATSAPP => $phone];
        }

        return $reach;
    }
}
