<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\Backups;
use App\Billing\TellPlatform;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Daily: one encrypted backup (database + private files), then old ones are removed. */
#[Signature('backup:run')]
#[Description('Make an encrypted backup of the database and the private school files.')]
final class RunBackup extends Command
{
    public function handle(Backups $backups): int
    {
        try {
            $file = $backups->run();
        } catch (Throwable $e) {
            report($e);
            TellPlatform::send('SchoolMS backup FAILED', 'Today\'s backup failed: '.$e->getMessage(), ownerOnly: true);
            $this->error('The backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $deleted = $backups->prune();
        $this->info('Backup made: '.basename($file).' ('.(int) round((int) filesize($file) / 1024).' KB). Old backups removed: '.$deleted.'.');

        return self::SUCCESS;
    }
}
