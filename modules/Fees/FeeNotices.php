<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Models\School;
use App\Money\Money;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Fees\Models\FeeReminderRun;
use Modules\Fees\Models\Payment;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/**
 * What parents hear about fees: a receipt when money is paid for their child, and the fee
 * reminders on the school's reminder days (D96, D113). Reminders go out once a day, in the
 * morning of the school's own time zone.
 */
final class FeeNotices
{
    public const RECEIPT = 'fees.receipt';

    public const REMINDER = 'fees.reminder';

    /** Reminders are sent from this hour of the school's day. */
    public const REMINDER_HOUR = 8;

    public function __construct(
        private readonly Notifier $notifier,
        private readonly Families $families,
        private readonly Debtors $debtors,
    ) {}

    public function receipt(School $school, Student $student, Payment $payment): int
    {
        $parents = $this->families->parentsOf([$student->id]);

        if ($parents === []) {
            return 0;
        }

        return $this->notifier->send(self::RECEIPT, $parents, Message::lang('fees.notify.receipt_title', 'fees.notify.receipt_body', [
            'name' => $this->name($student),
            'amount' => Money::format($payment->amount, $school->currency),
            'receipt' => $payment->receipt_no,
            'balance' => Money::format($payment->balance_after, $school->currency),
        ]));
    }

    /**
     * Sends today's reminders of the current school, once a day after the morning hour.
     *
     * @return int parents told (0 when it is too early or today was already done)
     */
    public function remindToday(School $school): int
    {
        $local = CarbonImmutable::now($school->timezone);

        if ($local->hour < self::REMINDER_HOUR) {
            return 0;
        }

        $day = $local->toDateString();

        try {
            return DB::transaction(function () use ($school, $day): int {
                // Claimed first: a second run the same day stops here (unique school + day).
                $run = FeeReminderRun::query()->create(['day' => $day, 'students' => 0, 'parents' => 0]);
                $due = $this->debtors->reminders(null, $day);
                $parents = $this->families->parentsByStudent(array_map(fn (array $r): int => $r['student']->id, $due));
                $told = 0;
                $students = 0;

                foreach ($due as $row) {
                    $to = $parents[$row['student']->id] ?? [];

                    if ($to === []) {
                        continue;
                    }

                    // The earliest fee decides the words: "by <day>" or "it was due on <day>".
                    $first = $row['items'][0];
                    $late = $first['offset'] > 0;
                    $told += $this->notifier->send(self::REMINDER, $to, Message::lang(
                        'fees.notify.reminder_title',
                        $late ? 'fees.notify.overdue_body' : 'fees.notify.reminder_body',
                        ['name' => $this->name($row['student']), 'amount' => Money::format($row['total'], $school->currency),
                            'date' => SchoolDates::day($school, $first['charge']->due_on->toDateString())],
                    ));
                    $students++;
                }

                $run->update(['students' => $students, 'parents' => $told]);

                return $told;
            });
        } catch (UniqueConstraintViolationException) {
            return 0;
        }
    }

    private function name(Student $student): string
    {
        return trim($student->first_name.' '.$student->last_name);
    }
}
