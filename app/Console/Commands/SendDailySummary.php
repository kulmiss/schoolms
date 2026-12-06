<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Billing\TellPlatform;
use App\Operations\DailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Every morning: yesterday in a few lines to the owner (email + Telegram). */
#[Signature('summary:daily {--day= : Which day (YYYY-MM-DD), default yesterday (UTC)} {--print : Only show it here}')]
#[Description('Send the owner the daily summary.')]
final class SendDailySummary extends Command
{
    public function handle(DailySummary $summary): int
    {
        $option = (string) $this->option('day');
        try {
            $day = $option !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $option, 'UTC') : CarbonImmutable::now('UTC')->subDay();
        } catch (\Throwable) {
            $day = null;
        }

        if (! $day instanceof CarbonImmutable || ($option !== '' && $day->toDateString() !== $option)) {
            $this->error('Use a day like 2026-12-04.');

            return self::FAILURE;
        }

        $message = $summary->for($day);
        $this->line($message['subject']);
        $this->line($message['text']);

        if (! $this->option('print')) {
            TellPlatform::send($message['subject'], $message['text'], ownerOnly: true);
        }

        return self::SUCCESS;
    }
}
