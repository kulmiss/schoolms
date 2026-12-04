<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\School;
use App\Stats\Stats;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Nightly: the last days of every school are counted again (a safety net), and a year is counted ahead for fast dashboards. */
#[Signature('stats:recount')]
#[Description('Count the last 7 days again and a year ahead for dashboards, in every school.')]
final class RecountStats extends Command
{
    public function handle(CurrentSchool $context): int
    {
        $total = 0;

        $schools = 0;

        School::query()->orderBy('id')->each(function (School $school) use ($context, &$total, &$schools): void {
            $context->runAs($school, function () use (&$total): void {
                $stats = app(Stats::class);
                $total += $stats->recountRecent();
                $stats->countAhead();
            });
            $schools++;
        });

        $this->info("Counted again $total day(s); counted ahead in $schools school(s).");

        return self::SUCCESS;
    }
}
