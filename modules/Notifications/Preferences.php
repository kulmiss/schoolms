<?php

declare(strict_types=1);

namespace Modules\Notifications;

use App\Features\Features;
use App\Models\School;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Notifications\Models\NotificationPreference;

/**
 * Who gets what, how: per person, kind and channel (brief: parents choose per type AND channel).
 * Until a person chooses, the kind's own defaults apply. The school can switch whole channels
 * off. The app (the bell) is always on.
 */
final class Preferences
{
    public function __construct(
        private readonly NotificationTypes $types,
        private readonly SchoolSettings $settings,
        private readonly Features $features,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * Channels the school allows (settings), always with the app.
     *
     * @return list<string>
     */
    public function schoolChannels(): array
    {
        $on = [Channel::APP];

        foreach ([Channel::PUSH, Channel::EMAIL, Channel::SMS, Channel::WHATSAPP] as $channel) {
            if ($this->settings->bool("notifications.$channel")) {
                $on[] = $channel;
            }
        }

        return $on;
    }

    /**
     * The channels each person wants for this kind, within what the school allows.
     *
     * @param  list<int>  $userIds
     * @return array<int, list<string>> user id => channels
     */
    public function channelsFor(NotificationType $type, array $userIds): array
    {
        $school = $this->schoolChannels();
        $chosen = NotificationPreference::query()->whereIn('user_id', $userIds)->where('type', $type->key)->get()->groupBy('user_id');
        $result = [];

        foreach ($userIds as $id) {
            $mine = $chosen->get($id);
            $wanted = [];

            foreach ($type->allowed as $channel) {
                $saved = $mine?->firstWhere('channel', $channel);
                $on = $channel === Channel::APP || ($saved !== null ? $saved->enabled : in_array($channel, $type->defaults, true));

                if ($on && in_array($channel, $school, true)) {
                    $wanted[] = $channel;
                }
            }

            $result[$id] = $wanted;
        }

        return $result;
    }

    /**
     * One person's choices, for the settings screen: every kind they may get, with each channel.
     *
     * @param  list<string>  $audiences
     * @return list<array{type: NotificationType, channels: array<string, bool>}>
     */
    public function table(int $userId, array $audiences): array
    {
        $saved = NotificationPreference::query()->where('user_id', $userId)->get()->groupBy('type');
        $rows = [];

        foreach ($this->types->all() as $type) {
            if (! in_array($type->audience, $audiences, true) || ! $this->isOn($type)) {
                continue;
            }

            $channels = [];

            foreach ($type->allowed as $channel) {
                $s = $saved->get($type->key)?->firstWhere('channel', $channel);
                $channels[$channel] = $channel === Channel::APP || ($s !== null ? $s->enabled : in_array($channel, $type->defaults, true));
            }

            $rows[] = ['type' => $type, 'channels' => $channels];
        }

        return $rows;
    }

    /** A kind of a module (or feature) the school has switched off is not shown and not sent. */
    public function isOn(NotificationType $type): bool
    {
        return $type->feature === null || $this->features->enabled($type->feature, School::query()->findOrFail($this->context->idOrFail()));
    }

    public function set(int $userId, string $typeKey, string $channel, bool $enabled): void
    {
        $type = $this->types->get($typeKey);

        if ($channel === Channel::APP || ! in_array($channel, $type->allowed, true)) {
            throw new InvalidArgumentException('This channel cannot be changed for this kind.');
        }

        DB::transaction(fn () => NotificationPreference::query()->updateOrCreate(
            ['user_id' => $userId, 'type' => $type->key, 'channel' => $channel], ['enabled' => $enabled]));
    }
}
