<?php

declare(strict_types=1);

namespace App\Notify;

/** How a notification reaches a person. "app" (the bell) is always kept. */
final class Channel
{
    public const APP = 'app';

    public const PUSH = 'push';

    public const EMAIL = 'email';

    public const SMS = 'sms';

    public const WHATSAPP = 'whatsapp';

    public const ALL = [self::APP, self::PUSH, self::EMAIL, self::SMS, self::WHATSAPP];

    /** Channels that cost credits (D119). */
    public const PAID = [self::SMS, self::WHATSAPP];
}
