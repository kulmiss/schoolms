<?php

declare(strict_types=1);

namespace Modules\Fraud;

use App\Access\Access;
use App\Features\Features;
use App\Fraud\FraudAlarm;
use App\Fraud\QuietAlarm;
use App\Models\ActivityEntry;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Modules\Fraud\Models\FraudAlert;

/**
 * Fraud checks with the school's own limits (D163); the owner (and anyone given fraud.view) hears at once.
 * While the module is off for a school nothing is alerted and the default "big change" rule applies.
 */
final class FraudDesk implements FraudAlarm
{
    public const ALERT = 'fraud.alert';

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Features $features,
        private readonly SchoolSettings $settings,
        private readonly Access $access,
        private readonly Notifier $notifier,
        private readonly QuietAlarm $quiet,
    ) {}

    public function isBigMarkChange(float $points, bool $passFailChanged): bool
    {
        if (! $this->on()) {
            return $this->quiet->isBigMarkChange($points, $passFailChanged);
        }

        // More than the limit (D166); a tiny margin so 20.000000001 from division counts as 20.
        return $passFailChanged || $points > $this->settings->int('fraud.mark_points') + 1e-9;
    }

    public function markChanged(User $by, string $label, float $points, bool $passFailChanged): void
    {
        if ($this->on() && $this->isBigMarkChange($points, $passFailChanged)) {
            $this->alert('mark_change', $by->id, $by->name, $label,
                ['points' => round($points, 1), 'limit' => $this->settings->int('fraud.mark_points'), 'pass_fail' => $passFailChanged ? 1 : 0]);
        }
    }

    public function voided(User $by, string $label, bool $afterClosing, int $voidsToday): void
    {
        if (! $this->on()) {
            return;
        }

        if ($afterClosing) {
            $this->alert('void_after_closing', $by->id, $by->name, $label, []);
        }

        $limit = $this->settings->int('fraud.voids_per_day');

        // Once a day per person: when the count reaches the limit.
        if ($voidsToday === $limit) {
            $this->alert('many_voids', $by->id, $by->name, $label, ['count' => $voidsToday, 'limit' => $limit]);
        }
    }

    public function deleted(int $actorUserId): void
    {
        if (! $this->on()) {
            return;
        }

        $limit = $this->settings->int('fraud.deletions_per_hour');
        $hourAgo = now()->subHour();
        $count = ActivityEntry::query()->where('actor_user_id', $actorUserId)->where('created_at', '>=', $hourAgo)
            ->where(fn ($q) => $q->where('action', 'like', '%.deleted')->orWhere('action', 'like', '%.archived'))->count();

        // Once per hour per person: when they reach the limit and no alert was sent for them in the last hour.
        if ($count >= $limit && ! FraudAlert::query()->where('kind', 'deletions')->where('user_id', $actorUserId)->where('created_at', '>=', $hourAgo)->exists()) {
            $this->alert('deletions', $actorUserId, (string) User::query()->whereKey($actorUserId)->value('name'), null, ['count' => $count, 'limit' => $limit]);
        }
    }

    private function on(): bool
    {
        $school = $this->context->get();

        return $school !== null && $this->features->enabled('fraud', $school);
    }

    /**
     * @param  array<string, int|float|string>  $details
     */
    private function alert(string $kind, int $userId, string $name, ?string $label, array $details): void
    {
        $alert = FraudAlert::query()->create(['kind' => $kind, 'user_id' => $userId, 'user_name' => mb_substr($name, 0, 120),
            'label' => $label === null ? null : mb_substr($label, 0, 255), 'details' => $details]);
        $body = $kind === 'mark_change' && ($details['pass_fail'] ?? 0) === 1 ? 'mark_pass_fail' : $kind;
        $this->notifier->send(self::ALERT, $this->access->holders('fraud.view'), Message::lang('fraud.notify.title', 'fraud.notify.'.$body,
            ['name' => $alert->user_name, 'label' => (string) $alert->label] + array_map(strval(...), $details), '/fraud'));
    }
}
