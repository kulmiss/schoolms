<?php

declare(strict_types=1);

namespace Modules\Notifications\Watchdog;

use App\Models\School;
use App\Operations\WatchdogCheck;
use Illuminate\Support\Facades\DB;
use Modules\Notifications\Credits;

/**
 * Schools that send SMS/WhatsApp and are running out of credits (brief §9: "low SMS credits"),
 * so SchoolMS can offer more before messages stop. Only schools that used credits in the last
 * 30 days count (never the demo or closed schools).
 */
final class LowCreditsCheck implements WatchdogCheck
{
    public function __construct(private readonly Credits $credits) {}

    public function problems(): array
    {
        $limit = (int) config('schoolms.watchdog.low_sms_credits');
        $active = DB::table('message_credits')->where('kind', 'used')->where('message_credits.created_at', '>=', now()->subDays(30))
            ->join('schools', 'schools.id', '=', 'message_credits.school_id')
            ->where('schools.is_demo', false)->where('schools.status', '!=', School::STATUS_CLOSED)->whereNull('schools.deleted_at')
            ->distinct()->orderBy('message_credits.school_id')->pluck('message_credits.school_id');
        $problems = [];

        foreach ($active as $schoolId) {
            $left = $this->credits->balance((int) $schoolId);

            if ($left < $limit) {
                $name = (string) School::query()->whereKey($schoolId)->value('name');
                $problems[] = ['key' => 'sms.low.'.$schoolId, 'text' => "$name has only $left SMS/WhatsApp credits left."];
            }
        }

        return $problems;
    }
}
