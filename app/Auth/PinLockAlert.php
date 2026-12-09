<?php

declare(strict_types=1);

namespace App\Auth;

use App\Access\Access;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Tenancy\CurrentSchool;

/**
 * A PIN that locks after too many wrong tries is told to each school of that person, to the people
 * who hold "members.security_alerts" (principal and vice principal by default) and the owner (D60).
 */
final class PinLockAlert
{
    public const TYPE = 'security.pin_locked';

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
        private readonly Notifier $notifier,
    ) {}

    public function send(User $user): void
    {
        $schools = Membership::query()->withoutGlobalScopes()->where('user_id', $user->id)->where('status', Membership::STATUS_ACTIVE)->pluck('school_id');

        foreach (School::query()->whereIn('id', $schools)->where('status', School::STATUS_ACTIVE)->orderBy('id')->get() as $school) {
            $this->context->runAs($school, function () use ($user): void {
                $this->access->flush();
                $this->notifier->send(self::TYPE, $this->access->holders('members.security_alerts'), Message::lang(
                    'security.pin_locked_title',
                    'security.pin_locked_body',
                    ['name' => $user->name, 'username' => (string) $user->username],
                ));
            });
        }
    }
}
