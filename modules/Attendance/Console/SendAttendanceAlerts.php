<?php

declare(strict_types=1);

namespace Modules\Attendance\Console;

use App\Features\Features;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Attendance\AlertSender;

/** Tells parents when their child was absent or late (every 5 minutes, D73). */
final class SendAttendanceAlerts extends Command
{
    protected $signature = 'attendance:send-alerts';

    protected $description = 'Tell parents when their child was marked absent or late';

    public function handle(Features $features, CurrentSchool $context, AlertSender $sender): int
    {
        $sent = 0;

        foreach (School::query()->where('status', School::STATUS_ACTIVE)->orderBy('id')->cursor() as $school) {
            if (! $features->enabled('attendance', $school)) {
                continue;
            }

            $sent += $context->runAs($school, fn (): int => $sender->run($school));
        }

        $this->info("Parents told: $sent");

        return self::SUCCESS;
    }
}
