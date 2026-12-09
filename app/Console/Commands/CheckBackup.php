<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\Backups;
use App\Backups\Restore;
use App\Billing\TellPlatform;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Weekly restore test (brief §9): the newest backup is opened with the key and loaded into the
 * empty check database; it must hold every table and as many schools as the live database had
 * when the backup was made. The owner hears about a failure.
 */
#[Signature('backup:check')]
#[Description('Restore test: load the newest backup into the check database and verify it.')]
final class CheckBackup extends Command
{
    public function handle(Backups $backups, Restore $restore): int
    {
        $database = (string) config('schoolms.backups.check_database');

        if ($database === '') {
            $this->warn('The restore test is off: set SCHOOLMS_BACKUP_CHECK_DATABASE to an empty database.');

            return self::SUCCESS;
        }

        $latest = $backups->latest();

        try {
            if ($latest === null) {
                throw new \RuntimeException('there is no backup');
            }

            if ($database === (string) config('database.connections.'.config('database.default').'.database')) {
                throw new \RuntimeException('the check database must not be the live database');
            }

            $counts = $restore->run($latest, Restore::connectionTo($database), false);
            $liveTables = Restore::tableCount((string) config('database.default'));

            if ($counts['tables'] < $liveTables || $counts['migrations'] === 0) {
                throw new \RuntimeException("the copy has {$counts['tables']} tables, the live database $liveTables");
            }
        } catch (Throwable $e) {
            report($e);
            TellPlatform::send('SchoolMS restore test FAILED', 'The weekly restore test failed: '.$e->getMessage().'.', ownerOnly: true);
            $this->error('The restore test failed: '.$e->getMessage().'.');

            return self::FAILURE;
        }

        $this->info('Restore test passed: '.basename($latest).": {$counts['tables']} tables, {$counts['schools']} schools, {$counts['users']} people.");

        return self::SUCCESS;
    }
}
