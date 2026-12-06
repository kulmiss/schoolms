<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Operations\Watchdog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Every 15 minutes: errors, queue, backups, disk, SMS credits (and checks modules add). */
#[Signature('watchdog:check')]
#[Description('Check the health of SchoolMS and tell the owner about problems.')]
final class RunWatchdog extends Command
{
    public function handle(Watchdog $watchdog): int
    {
        $result = $watchdog->run();

        foreach ($result['problems'] as $problem) {
            $this->warn('• '.$problem['text']);
        }

        $this->info($result['problems'] === [] ? 'All is well.' : count($result['told']).' told now (the others were told recently).');

        return self::SUCCESS;
    }
}
