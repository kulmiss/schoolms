<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\Backups;
use App\Backups\Restore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Puts a backup back. Into another database (--database=name) it is safe to try at any time;
 * into the live database it replaces EVERYTHING, so it needs --force and a typed "RESTORE".
 */
#[Signature('backup:restore {file? : The backup file (default: the newest)} {--database= : Another, empty database to load into} {--files : Also put the private school files back} {--force : Allow replacing the live database}')]
#[Description('Restore an encrypted backup (into another database, or the live one with --force).')]
final class RestoreBackup extends Command
{
    public function handle(Backups $backups, Restore $restore): int
    {
        $file = (string) ($this->argument('file') ?? $backups->latest() ?? '');

        if ($file === '' || ! is_file($file)) {
            $this->error('No backup file found.');

            return self::FAILURE;
        }

        $other = (string) $this->option('database');
        $live = $other === '';

        if ($live && ! $this->option('force')) {
            $this->error('This would replace the LIVE database. Use --database=<empty database> to try it safely, or --force to really restore.');

            return self::FAILURE;
        }

        if (! $live && $this->option('files')) {
            $this->error('Files are only put back with a live restore (--force), so a test never touches them.');

            return self::FAILURE;
        }

        if ($live && $this->input->isInteractive() && $this->ask('Everything in the live database will be replaced by '.basename($file).'. Type RESTORE to go on') !== 'RESTORE') {
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        }

        $connection = $live ? (string) config('database.default') : Restore::connectionTo($other);

        try {
            $counts = $restore->run($file, $connection, $live && (bool) $this->option('files'));
        } catch (Throwable $e) {
            report($e);
            $this->error('The restore failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restored '.basename($file).": {$counts['tables']} tables, {$counts['schools']} schools, {$counts['users']} people, {$counts['migrations']} migrations, {$counts['files']} files.");

        return self::SUCCESS;
    }
}
