<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Platform\SchoolRetention;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Daily: warn owners 7 days before, then delete closed schools' data on the chosen day (D170). */
#[Signature('schools:retention')]
#[Description('Warn and delete the data of closed schools on their chosen day.')]
final class SchoolRetentionCommand extends Command
{
    public function handle(SchoolRetention $retention): int
    {
        $done = $retention->run();
        $this->info("Warned: {$done['warned']} · deleted: {$done['deleted']} · failed: {$done['failed']}");

        return $done['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
