<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * The live demo (D5): the same app on its own address and its own database
 * (SCHOOLMS_DEMO_DATABASE=true). It never sends real email, SMS or push, and nobody can
 * lock other visitors out of the demo accounts.
 */
final class LiveDemo
{
    public static function on(): bool
    {
        return config('schoolms.demo_database') === true;
    }

    /**
     * What the app's banner needs on the demo, or null elsewhere: where to start a real school
     * (the main site; sign-up is closed on the demo).
     *
     * @return array{signup_url: string|null}|null
     */
    public static function banner(): ?array
    {
        if (! self::on()) {
            return null;
        }

        $main = rtrim((string) config('schoolms.landing.main_url'), '/');

        return ['signup_url' => $main === '' ? null : $main.'/sign-up'];
    }

    /** Called once at boot: on the demo, every message is only written to the log. */
    public static function silence(): void
    {
        if (! self::on()) {
            return;
        }

        config([
            'mail.default' => 'log',
            'schoolms.notifications.fake' => true,
        ]);
    }
}
