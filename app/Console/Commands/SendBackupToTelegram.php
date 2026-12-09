<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\Backups;
use App\Billing\TellPlatform;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Weekly: the newest backup also goes to the owner's Telegram (in parts; the key never does). */
#[Signature('backup:telegram')]
#[Description('Send the newest encrypted backup to the owner\'s Telegram.')]
final class SendBackupToTelegram extends Command
{
    public function handle(Backups $backups): int
    {
        $latest = $backups->latest();

        if ($latest === null) {
            $this->error('There is no backup to send.');

            return self::FAILURE;
        }

        try {
            $parts = $backups->sendToTelegram($latest);
        } catch (Throwable $e) {
            report($e);
            TellPlatform::send('SchoolMS weekly backup copy FAILED', 'The weekly copy to Telegram failed: '.$e->getMessage(), ownerOnly: true);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Sent '.basename($latest).' to Telegram in '.$parts.' '.($parts === 1 ? 'part' : 'parts').'.');

        return self::SUCCESS;
    }
}
