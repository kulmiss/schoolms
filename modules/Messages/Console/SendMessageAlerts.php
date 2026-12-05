<?php

declare(strict_types=1);

namespace Modules\Messages\Console;

use App\Features\Features;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Messages\Inbox;

/** Tells staff about parent messages that came outside office hours, once the hours start (D131). */
final class SendMessageAlerts extends Command
{
    protected $signature = 'messages:send-alerts';

    protected $description = 'Tell staff about parent messages that waited for office hours';

    public function handle(Features $features, CurrentSchool $context, Inbox $inbox): int
    {
        $told = 0;

        foreach (School::query()->where('status', School::STATUS_ACTIVE)->orderBy('id')->cursor() as $school) {
            if ($features->enabled('messages', $school)) {
                $told += $context->runAs($school, fn (): int => $inbox->sendDueAlerts());
            }
        }

        $this->info("Staff told: $told");

        return self::SUCCESS;
    }
}
