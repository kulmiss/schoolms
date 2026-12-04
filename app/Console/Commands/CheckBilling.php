<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Billing\BillingCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Hourly: plan-end reminders, then Free or read-only after the grace days (brief + D164). */
#[Signature('billing:check')]
#[Description('Send plan-end reminders and end plans after the 7 grace days.')]
final class CheckBilling extends Command
{
    public function handle(BillingCheck $check): int
    {
        $done = $check->run();
        $this->info("Reminders: {$done['reminded']} · to Free: {$done['to_free']} · read-only: {$done['read_only']}");

        return self::SUCCESS;
    }
}
