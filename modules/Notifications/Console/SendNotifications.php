<?php

declare(strict_types=1);

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Modules\Notifications\Outbox;

/** Sends what waits in the outbox, a little at a time (every minute). */
final class SendNotifications extends Command
{
    protected $signature = 'notifications:send';

    protected $description = 'Send waiting push, email, SMS and WhatsApp notifications (a batch per channel)';

    public function handle(Outbox $outbox): int
    {
        foreach ($outbox->run() as $channel => $count) {
            if ($count > 0) {
                $this->line("$channel: $count");
            }
        }

        return self::SUCCESS;
    }
}
