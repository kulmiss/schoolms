<?php

declare(strict_types=1);

namespace Modules\Leave;

use App\Access\Access;
use App\Models\Membership;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Calendar\SchoolCalendar;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;

/** Staff leave: types, balances, requests and decisions (D157–D158), and unpaid days for payroll (D161). */
final class LeaveBook
{
    public const NEW_REQUEST = 'leave.new';

    public const DECIDED = 'leave.decided';

    /** The ready list a school starts with; the school changes it. [name, days per year (null = no limit), paid] */
    public const DEFAULTS = [
        ['Annual leave', 21, true],
        ['Sick leave', 10, true],
        ['Maternity leave', 90, true],
        ['Paternity leave', 5, true],
        ['Unpaid leave', null, false],
    ];

    public function __construct(
        private readonly Access $access,
        private readonly SchoolCalendar $calendar,
        private readonly Notifier $notifier,
    ) {}

    /**
     * The school's leave types (made from the ready list the first time).
     *
     * @return Collection<int, LeaveType>
     */
    public function types(): Collection
    {
        if (! LeaveType::query()->exists()) {
            DB::transaction(function (): void {
                if (LeaveType::query()->lockForUpdate()->exists()) {
                    return;
                }

                foreach (self::DEFAULTS as $i => [$name, $days, $paid]) {
                    LeaveType::query()->create(['name' => $name, 'days_per_year' => $days, 'paid' => $paid, 'position' => $i + 1]);
                }
            });
        }

        return LeaveType::query()->orderBy('position')->orderBy('id')->get();
    }

    public function mayApprove(User $user): bool
    {
        return $this->access->can($user, 'leave.approve');
    }

    /**
     * The school year a day counts in: the one that holds it, or else the next one (the gap before a year).
     */
    public function yearOf(string $day): ?AcademicYear
    {
        return AcademicYear::query()->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->first()
            ?? AcademicYear::query()->where('starts_on', '>', $day)->orderBy('starts_on')->first();
    }

    /**
     * Balance per type for one person in one school year: allowed, taken (approved), waiting (pending), left.
     *
     * @return list<array{type: LeaveType, allowed: int|null, taken: int, waiting: int, left: int|null}>
     */
    public function balances(int $membershipId, AcademicYear $year): array
    {
        $used = LeaveRequest::query()->where('membership_id', $membershipId)->where('academic_year_id', $year->id)
            ->whereIn('status', [LeaveRequest::APPROVED, LeaveRequest::PENDING])->get()->groupBy('leave_type_id');

        return array_values($this->types()->map(function (LeaveType $t) use ($used): array {
            $mine = $used->get($t->id) ?? collect();
            $taken = (int) $mine->where('status', LeaveRequest::APPROVED)->sum('days');
            $waiting = (int) $mine->where('status', LeaveRequest::PENDING)->sum('days');

            return ['type' => $t, 'allowed' => $t->days_per_year, 'taken' => $taken, 'waiting' => $waiting,
                'left' => $t->days_per_year === null ? null : max(0, $t->days_per_year - $taken - $waiting)];
        })->all());
    }

    /**
     * A staff member asks for leave. Checks the dates, the school year, overlaps and the days left.
     *
     * @param  array{type: string, starts_on: string, ends_on: string, reason: string|null}  $data
     */
    public function request(User $user, array $data): LeaveRequest
    {
        $membership = $this->access->membership($user) ?? abort(403);
        $type = LeaveType::query()->where('ulid', $data['type'])->where('active', true)->first()
            ?? throw ValidationException::withMessages(['type' => __('Choose a kind of leave.')]);
        [$from, $to] = [$data['starts_on'], $data['ends_on']];

        if ($to < $from) {
            throw ValidationException::withMessages(['ends_on' => __('The last day must be on or after the first day.')]);
        }

        $year = $this->yearOf($from) ?? throw ValidationException::withMessages(['starts_on' => __('There is no school year for these dates.')]);

        if ($to > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages(['ends_on' => __('Leave cannot run into the next school year. Ask for two parts.')]);
        }

        $days = count($this->calendar->openDaysBetween($from, $to));
        $days > 0 || throw ValidationException::withMessages(['starts_on' => __('There are no working days in these dates.')]);

        return DB::transaction(function () use ($membership, $type, $from, $to, $days, $year, $data): LeaveRequest {
            // Locked: two requests at once must not both pass the checks.
            $mine = LeaveRequest::query()->where('membership_id', $membership->id)
                ->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])->lockForUpdate()->get();

            if ($mine->contains(fn (LeaveRequest $r): bool => $r->starts_on->toDateString() <= $to && $r->ends_on->toDateString() >= $from)) {
                throw ValidationException::withMessages(['starts_on' => __('You already asked for leave on some of these days.')]);
            }

            if ($type->days_per_year !== null) {
                $used = (int) $mine->where('leave_type_id', $type->id)->where('academic_year_id', $year->id)->sum('days');
                $left = max(0, $type->days_per_year - $used);

                if ($days > $left) {
                    throw ValidationException::withMessages(['ends_on' => __('Only :left days of :type are left this school year; this asks for :days.',
                        ['left' => $left, 'type' => $type->name, 'days' => $days])]);
                }
            }

            $request = LeaveRequest::query()->create(['membership_id' => $membership->id, 'leave_type_id' => $type->id,
                'academic_year_id' => $year->id, 'starts_on' => $from, 'ends_on' => $to, 'days' => $days, 'reason' => $data['reason'],
                'status' => LeaveRequest::PENDING]);
            $this->notifier->send(self::NEW_REQUEST, array_values(array_diff($this->access->holders('leave.approve'), [(int) $membership->user_id])),
                Message::lang('leave.notify.new.title', 'leave.notify.new.body', ['name' => (string) $membership->user?->name, 'type' => $type->name,
                    'days' => $days], '/leave'));

            return $request;
        });
    }

    /** Approve or refuse a pending request. Nobody decides their own (D158). */
    public function decide(User $user, LeaveRequest $request, bool $approve, ?string $note): LeaveRequest
    {
        $by = $this->access->membership($user) ?? abort(403);
        $request->membership_id !== $by->id || throw ValidationException::withMessages(['request' => __('Someone else must decide your own leave.')]);

        return DB::transaction(function () use ($request, $approve, $note, $by): LeaveRequest {
            $fresh = LeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== LeaveRequest::PENDING) {
                throw ValidationException::withMessages(['request' => __('This request was already decided.')]);
            }

            $fresh->update(['status' => $approve ? LeaveRequest::APPROVED : LeaveRequest::REFUSED, 'decided_by' => $by->id, 'decided_at' => now(),
                'decision_note' => $note]);
            $owner = (int) Membership::query()->whereKey($fresh->membership_id)->value('user_id');
            $this->notifier->send(self::DECIDED, [$owner], Message::lang($approve ? 'leave.notify.approved.title' : 'leave.notify.refused.title',
                'leave.notify.decided.body', ['type' => (string) $fresh->type?->name, 'days' => $fresh->days], '/leave'));

            return $fresh;
        });
    }

    /**
     * Cancel: the person cancels their own pending request; an approver cancels an approved one
     * (unless its pay month is locked — see LeaveLocks).
     */
    public function cancel(User $user, LeaveRequest $request): LeaveRequest
    {
        $by = $this->access->membership($user) ?? abort(403);
        $own = $request->membership_id === $by->id;

        return DB::transaction(function () use ($request, $own, $user): LeaveRequest {
            $fresh = LeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $allowed = match ($fresh->status) {
                LeaveRequest::PENDING => $own || $this->mayApprove($user),
                LeaveRequest::APPROVED => ! $own && $this->mayApprove($user),
                default => false,
            };
            $allowed || throw ValidationException::withMessages(['request' => __('This request cannot be cancelled.')]);

            foreach (app()->tagged(LeaveLock::TAG) as $lock) {
                if ($lock instanceof LeaveLock && $fresh->status === LeaveRequest::APPROVED && $lock->locks($fresh)) {
                    throw ValidationException::withMessages(['request' => __('Pay for these days is already approved; it cannot be cancelled now.')]);
                }
            }

            $fresh->update(['status' => LeaveRequest::CANCELLED]);

            return $fresh;
        });
    }

    /**
     * Approved unpaid leave days of one person between two days (working days only) — for payroll (D161).
     */
    public function unpaidDays(int $membershipId, string $from, string $to): int
    {
        $days = 0;

        foreach (LeaveRequest::query()->with('type')->where('membership_id', $membershipId)->where('status', LeaveRequest::APPROVED)
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->get() as $r) {
            if ($r->type?->paid === false) {
                $days += count($this->calendar->openDaysBetween(max($from, $r->starts_on->toDateString()), min($to, $r->ends_on->toDateString())));
            }
        }

        return $days;
    }
}
