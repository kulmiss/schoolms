<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Minishlink\WebPush\WebPush;
use RuntimeException;

/** Makes the push sender from the server's keys (tests replace it). */
class WebPushFactory
{
    public function make(): WebPush
    {
        $public = config('services.webpush.public_key');
        $private = config('services.webpush.private_key');

        if (! is_string($public) || $public === '' || ! is_string($private) || $private === '') {
            throw new RuntimeException('No VAPID keys (php artisan notifications:vapid).');
        }

        return new WebPush(['VAPID' => ['subject' => (string) config('services.webpush.subject'), 'publicKey' => $public, 'privateKey' => $private]],
            ['TTL' => 86400]);
    }
}
