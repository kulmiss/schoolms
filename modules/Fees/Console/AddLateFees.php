<?php

declare(strict_types=1);

namespace Modules\Fees\Console;

use App\Features\Features;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Fees\LateFees;

/** Adds the late fees that are due (D91), school by school, each by its own date. Safe to run often. */
final class AddLateFees extends Command
{
    protected $signature = 'fees:late-fees';

    protected $description = 'Add late fees to instalments still unpaid after the grace days';

    public function handle(Features $features, CurrentSchool $context, LateFees $lateFees): int
    {
        $added = 0;

        foreach (School::query()->where('status', School::STATUS_ACTIVE)->orderBy('id')->cursor() as $school) {
            // Late fees come with discounts (Basic and Pro plans).
            if (! $features->enabled('fees.discounts', $school)) {
                continue;
            }

            $added += $context->runAs($school, fn (): int => $lateFees->apply($school));
        }

        $this->info("Late fees added: $added");

        return self::SUCCESS;
    }
}
