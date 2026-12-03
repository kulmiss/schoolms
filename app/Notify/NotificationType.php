<?php

declare(strict_types=1);

namespace App\Notify;

use InvalidArgumentException;

/**
 * A kind of notification a module sends (e.g. "attendance.absent"). People choose per type and
 * channel (brief); "defaults" are the channels used until they choose. "app" is always on.
 */
final readonly class NotificationType
{
    public const AUDIENCES = ['parent', 'student', 'staff'];

    /**
     * @param  list<string>  $defaults  channels used until the person chooses
     * @param  list<string>  $allowed  channels the person may choose from
     * @param  string|null  $feature  module or feature that must be on in the school (else nothing is sent or shown)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $audience,
        public array $defaults,
        public array $allowed = Channel::ALL,
        public ?string $feature = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_.]*$/', $key) !== 1) {
            throw new InvalidArgumentException("Notification type [$key] must look like \"module.name\".");
        }

        if (! in_array($audience, self::AUDIENCES, true)) {
            throw new InvalidArgumentException("Notification type [$key] has an unknown audience.");
        }

        foreach ([...$defaults, ...$allowed] as $channel) {
            if (! in_array($channel, Channel::ALL, true)) {
                throw new InvalidArgumentException("Notification type [$key] names an unknown channel [$channel].");
            }
        }

        if (array_diff($defaults, $allowed) !== [] || ! in_array(Channel::APP, $allowed, true)) {
            throw new InvalidArgumentException("Notification type [$key]: defaults must be allowed, and the app is always allowed.");
        }
    }
}
