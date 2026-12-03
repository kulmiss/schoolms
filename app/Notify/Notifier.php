<?php

declare(strict_types=1);

namespace App\Notify;

/**
 * Sends a notification to people of the current school (plug-in point, like FeeLock). The
 * Notifications module does the work; without it, nothing is sent (NullNotifier).
 */
interface Notifier
{
    /**
     * @param  list<int>  $userIds  the people (users) to tell
     * @return int how many people it was written for
     */
    public function send(string $type, array $userIds, Message $message): int;
}
