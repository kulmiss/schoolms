<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * "Log in as" (D162): only the platform owner, full access, at most 60 minutes, a banner,
 * and every change goes in the owner's private log. The owner stays signed in as
 * themselves: the session only remembers who they are viewing as, and each request is
 * answered as that person (App\Http\Middleware\ViewAs). Schools are not told each time.
 */
final class Impersonation
{
    public const SESSION_KEY = 'platform.view_as';

    /** Request attribute with the details for the banner. */
    public const INFO_ATTRIBUTE = 'platform.view_as.info';

    public const MINUTES = 60;

    public function __construct(
        private readonly PlatformAudit $audit,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @return array{id: string, owner: int, user: int, school: int, school_ulid: string, started: int, expires: int}|null
     */
    public static function current(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $data = $request->session()->get(self::SESSION_KEY);

        if (! is_array($data) || ! isset($data['id'], $data['owner'], $data['user'], $data['school'], $data['school_ulid'], $data['started'], $data['expires'])) {
            return null;
        }

        /** @var array{id: string, owner: int, user: int, school: int, school_ulid: string, started: int, expires: int} $data */
        return $data;
    }

    /**
     * Who the owner may view as: an active member of an open school, never SchoolMS staff.
     */
    public function canViewAs(User $owner, User $target, School $school): ?string
    {
        if ($owner->platform_role !== PlatformRole::Owner->value) {
            return (string) __('Only the platform owner can do this.');
        }

        // The owner is staff too, so this also stops viewing as yourself.
        if ($target->platform_role !== null) {
            return (string) __('You cannot view as SchoolMS staff.');
        }

        if ($school->status === School::STATUS_CLOSED || $school->status === School::STATUS_SUSPENDED) {
            return (string) __('This school is paused or closed. Open it first.');
        }

        $member = $this->context->bypass(fn (): bool => Membership::query()
            ->where('school_id', $school->id)->where('user_id', $target->id)->where('status', Membership::STATUS_ACTIVE)->exists());

        return $member ? null : (string) __('This person is not an active member of this school.');
    }

    public function start(Request $request, User $owner, User $target, School $school, string $reason): void
    {
        $now = now()->getTimestamp();
        $id = (string) Str::ulid();

        $this->audit->record('impersonation.started', $school, self::subject($target), [
            'session' => ['new' => $id],
            'reason' => ['new' => $reason],
            'minutes' => ['new' => self::MINUTES],
        ]);

        $request->session()->put(self::SESSION_KEY, [
            'id' => $id,
            'owner' => $owner->id,
            'user' => $target->id,
            'school' => $school->id,
            'school_ulid' => $school->ulid,
            'started' => $now,
            'expires' => $now + self::MINUTES * 60,
        ]);
        // A fresh session id: the old one can never be used for the view.
        $request->session()->migrate(true);
    }

    /**
     * Ends the view. Logged with why: the owner ended it, the time ran out, or the person
     * or school can no longer be viewed. Must run while the owner is the signed-in user.
     *
     * @param  'ended'|'timeout'|'invalid'  $why
     */
    public function end(Request $request, string $why): void
    {
        $data = self::current($request);
        $request->session()->forget(self::SESSION_KEY);

        if ($data === null) {
            return;
        }

        $target = User::query()->find($data['user']);
        $school = School::query()->find($data['school']);

        $this->audit->record('impersonation.ended', $school, $target === null ? null : self::subject($target), [
            'session' => ['new' => $data['id']],
            'why' => ['new' => $why],
            'minutes' => ['new' => intdiv(max(0, now()->getTimestamp() - $data['started']) + 59, 60)],
        ]);
    }

    /**
     * @return array{type: string, id: string, label: string}
     */
    public static function subject(User $user): array
    {
        return ['type' => 'user', 'id' => $user->ulid, 'label' => $user->name];
    }
}
