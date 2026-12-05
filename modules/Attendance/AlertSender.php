<?php

declare(strict_types=1);

namespace Modules\Attendance;

use App\Models\School;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/**
 * Tells parents "your child was absent / late" (D73). An alert waits a few minutes first, so a
 * teacher can still correct a wrong mark. Alerts older than a couple of days are not sent any more
 * (they are marked done): a parent should not get last week's news.
 */
final class AlertSender
{
    /** Minutes an alert waits before it is sent (time to correct a mark). */
    public const GRACE_MINUTES = 10;

    /** Days back an alert is still worth sending. */
    public const DAYS_BACK = 2;

    private const BATCH = 500;

    public function __construct(
        private readonly Notifier $notifier,
        private readonly Families $families,
    ) {}

    /** Sends the alerts waiting in the current school; returns how many were sent to parents. */
    public function run(School $school): int
    {
        $now = CarbonImmutable::now();
        $oldest = $now->setTimezone($school->timezone)->subDays(self::DAYS_BACK)->toDateString();
        $sent = 0;

        // Too old: done without telling anyone.
        AttendanceAlert::query()->whereNull('sent_at')->whereRaw('date(on_date) < ?', [$oldest])->update(['sent_at' => $now]);

        do {
            $batch = AttendanceAlert::query()->whereNull('sent_at')->where('created_at', '<=', $now->subMinutes(self::GRACE_MINUTES))
                ->orderBy('id')->limit(self::BATCH)->get();

            if ($batch->isEmpty()) {
                break;
            }

            DB::transaction(function () use ($batch, $school, $now, &$sent): void {
                // Claim them first: only alerts still waiting are sent (never twice).
                $claimed = AttendanceAlert::query()->whereIn('id', $batch->pluck('id'))->whereNull('sent_at')->lockForUpdate()->pluck('id')->all();
                AttendanceAlert::query()->whereIn('id', $claimed)->update(['sent_at' => $now]);
                $alerts = $batch->whereIn('id', $claimed);
                $parents = $this->families->parentsByStudent(array_values(array_unique($alerts->pluck('student_id')->map(fn ($id): int => (int) $id)->all())));
                $names = Student::query()->whereIn('id', array_keys($parents))->get(['id', 'first_name', 'last_name'])->keyBy('id');

                foreach ($alerts as $alert) {
                    $student = $names->get($alert->student_id);

                    if ($student === null || ($parents[$alert->student_id] ?? []) === []) {
                        continue;
                    }

                    $kind = $alert->kind === 'late' ? 'late' : 'absent';
                    $sent += $this->notifier->send("attendance.$kind", $parents[$alert->student_id], Message::lang(
                        "attendance.notify.{$kind}_title",
                        "attendance.notify.{$kind}_body",
                        ['name' => trim($student->first_name.' '.$student->last_name), 'date' => SchoolDates::day($school, $alert->on_date->toDateString())],
                    ));
                }
            });
        } while ($batch->count() === self::BATCH);

        return $sent;
    }
}
