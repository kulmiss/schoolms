<?php

declare(strict_types=1);

namespace Modules\Fees\Portal;

use App\Fees\FeeLock;
use App\Models\School;
use App\Models\User;
use App\Money\Money;
use App\Portal\PortalCard;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;

/** Parent portal: what one child owes, what is late, and the next fee due. */
final class FeesCard implements PortalCard
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly FeeLock $lock,
    ) {}

    public function order(): int
    {
        return 20;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);

        if ($student === null) {
            return null;
        }

        $school = School::query()->findOrFail($this->context->idOrFail());
        $today = now($school->timezone)->toDateString();
        $open = StudentCharge::query()->where('student_id', $student->id)->whereNull('cancelled_at')->whereRaw('amount > discount + paid')
            ->orderBy('due_on')->orderBy('id')->get();
        $owed = (int) $open->sum(fn (StudentCharge $c): int => $c->balance());
        $late = (int) $open->filter(fn (StudentCharge $c): bool => $c->due_on->toDateString() < $today)->sum(fn (StudentCharge $c): int => $c->balance());
        $next = $open->first(fn (StudentCharge $c): bool => $c->due_on->toDateString() >= $today);
        $money = fn (int $minor): string => Money::format($minor, $school->currency);

        return [
            'title' => 'fees.portal.title',
            'lines' => [
                ['label' => 'fees.portal.owed', 'value' => $money($owed)],
                ['label' => 'fees.portal.late', 'value' => $money($late), 'tone' => $late > 0 ? 'bad' : 'good'],
                $next === null
                    ? ['label' => 'fees.portal.next', 'value_key' => 'fees.portal.nothingDue', 'tone' => 'muted']
                    : ['label' => 'fees.portal.next', 'value' => $money($next->balance()).' · '.SchoolDates::day($school, $next->due_on->toDateString())],
            ],
            'link' => '/portal/fees/'.$student->ulid,
            'note' => $this->lock->isLocked($school, $student->id) ? 'fees.portal.locked' : null,
        ];
    }
}
