<?php

declare(strict_types=1);

namespace App\Operations;

/** One thing the watchdog looks at. Modules add their own (WatchdogChecks). */
interface WatchdogCheck
{
    /**
     * What is wrong right now; empty when all is well. The key stays the same while the same
     * problem lasts, so it is told once and again only after some hours.
     *
     * @return list<array{key: string, text: string}>
     */
    public function problems(): array;
}
