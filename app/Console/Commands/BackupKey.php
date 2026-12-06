<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Prints a new backup key. It is shown once and never saved by SchoolMS. */
#[Signature('backup:key')]
#[Description('Make a new backup key (copy it into SCHOOLMS_BACKUP_KEY and a password manager).')]
final class BackupKey extends Command
{
    public function handle(): int
    {
        $this->line('SCHOOLMS_BACKUP_KEY=base64:'.base64_encode(random_bytes(32)));
        $this->newLine();
        $this->warn('Put this line in the server .env AND keep a copy OFF the server (a password manager).');
        $this->warn('Without the key no backup can be opened. Never send it by Telegram or email.');

        return self::SUCCESS;
    }
}
