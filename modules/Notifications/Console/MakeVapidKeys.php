<?php

declare(strict_types=1);

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Makes the server's push keys once; they go into .env (never into the repo). */
final class MakeVapidKeys extends Command
{
    protected $signature = 'notifications:vapid';

    protected $description = 'Make the push (VAPID) keys to put in .env';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $this->line('Put these two lines in .env (keep the private key secret):');
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
