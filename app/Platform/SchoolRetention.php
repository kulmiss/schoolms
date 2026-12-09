<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\School;
use App\Platform\Mail\DataDeletionWarning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Data retention after a school closes (D170): Super Admin picks when the data is deleted
 * (default 90 days after closing) or keeps it. 7 days before, the owner gets an email; on
 * the day, everything is deleted for good. Runs daily.
 */
final class SchoolRetention
{
    public const DEFAULT_DAYS = 90;

    /** The owner always gets the 7-day warning in time. */
    public const MIN_DAYS = 7;

    public const WARNING_DAYS = 7;

    public function __construct(private readonly SchoolDataPurge $purge) {}

    public static function today(School $school): CarbonImmutable
    {
        return CarbonImmutable::parse(now($school->timezone)->toDateString());
    }

    /**
     * @return array{warned: int, deleted: int, failed: int}
     */
    public function run(): array
    {
        $done = ['warned' => 0, 'deleted' => 0, 'failed' => 0];

        School::query()->with('owner')->where('status', School::STATUS_CLOSED)->whereNotNull('delete_data_on')->whereNull('data_deleted_at')
            ->lazyById(50)
            ->each(function (School $school) use (&$done): void {
                $today = self::today($school);
                $day = CarbonImmutable::parse((string) $school->delete_data_on?->toDateString());

                if ($today->gte($day)) {
                    try {
                        $this->purge->run($school);
                        $done['deleted']++;
                    } catch (Throwable $e) {
                        // One school never stops the others; the error is reported and tried again tomorrow.
                        report($e);
                        $done['failed']++;
                    }

                    return;
                }

                if (! $school->delete_warning_sent && $today->gte($day->subDays(self::WARNING_DAYS))) {
                    $email = $school->owner->email ?? null;

                    if (is_string($email) && $email !== '' && ! (bool) config('schoolms.notifications.fake')) {
                        Mail::to($email)->send(new DataDeletionWarning($school->name, $day->format('j M Y')));
                    }

                    $school->forceFill(['delete_warning_sent' => true])->save();
                    $done['warned']++;
                }
            });

        return $done;
    }
}
