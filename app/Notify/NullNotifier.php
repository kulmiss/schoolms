<?php

declare(strict_types=1);

namespace App\Notify;

/** Used while no notifications module is installed: nobody is told. */
final class NullNotifier implements Notifier
{
    public function send(string $type, array $userIds, Message $message): int
    {
        return 0;
    }
}
