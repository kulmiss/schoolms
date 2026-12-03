<?php

declare(strict_types=1);

namespace Modules\Fees\Console;

use App\Features\Features;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Fees\FeeNotices;

/** Sends today's fee reminders to parents, once a day per school, in its morning (D96, D113). */
final class SendFeeReminders extends Command
{
    protected $signature = 'fees:send-reminders';

    protected $description = 'Send fee reminders to parents on the school\'s reminder days';

    public function handle(Features $features, CurrentSchool $context, FeeNotices $notices): int
    {
        $told = 0;

        foreach (School::query()->where('status', School::STATUS_ACTIVE)->orderBy('id')->cursor() as $school) {
            if (! $features->enabled('fees', $school)) {
                continue;
            }

            $told += $context->runAs($school, fn (): int => $notices->remindToday($school));
        }

        $this->info("Parents told: $told");

        return self::SUCCESS;
    }
}
