<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Access\Access;
use App\Features\Features;
use App\Http\Controllers\Controller;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\AttendanceBook;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Calendar\SchoolCalendar;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;

/**
 * A teacher's day: the classes to take attendance for and the lessons to teach,
 * with cover lessons, and what is already done. One tap from here to each list.
 */
final class TodayController extends Controller
{
    /** @var array<int, array<string, int>> session id => counts (one database question per request) */
    private array $counts = [];

    public function __construct(
        private readonly Access $access,
        private readonly AttendanceBook $book,
        private readonly CurrentSchool $context,
        private readonly Features $features,
        private readonly SchoolCalendar $calendar,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $membership = $this->access->membership($user) ?? abort(403);
        $date = $this->calendar->today();
        $mode = $this->book->mode();
        $empty = ['date' => $date, 'mode' => $mode, 'classes' => [], 'lessons' => []];

        if ($this->calendar->isWeekend($date)) {
            return response()->json($empty + ['closed' => 'weekend', 'holiday' => null]);
        }

        $holiday = $this->calendar->holidayOn($date);

        if ($holiday !== null) {
            return response()->json($empty + ['closed' => 'holiday', 'holiday' => $holiday->name]);
        }

        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();

        if ($year === null) {
            return response()->json($empty + ['closed' => 'no_year', 'holiday' => null]);
        }

        $sessions = AttendanceSession::query()->where('on_date', $date)->where('version', '>', 0)->get();
        $this->counts = $this->book->countsFor($sessions);
        $lessons = $this->lessons($year, $date, $membership->id);
        // A branch can be closed on its own (branch holiday) while the school is open.
        $open = $this->calendar->openOnDay($date);
        $closedBranch = fn (?int $branch): bool => ! $open($branch);

        $classes = $mode !== 'daily' ? collect() : Section::query()->with('schoolClass')
            ->where('class_teacher_id', $membership->id)->get()
            ->reject(fn (Section $s): bool => $closedBranch($s->branch_id))
            ->sortBy(fn (Section $s): string => sprintf('%08d %s', $s->schoolClass->sort ?? 0, $s->label()))
            ->values();

        return response()->json([
            'date' => $date,
            'mode' => $mode,
            'closed' => null,
            'holiday' => null,
            'classes' => $classes->map(fn (Section $s): array => [
                'section' => ['id' => $s->ulid, 'label' => $s->label()],
                'taken' => $this->taken($sessions, $s->id, 0),
            ])->all(),
            'lessons' => $lessons
                ->reject(fn (array $l): bool => $closedBranch($l['entry']->section?->branch_id))
                ->map(function (array $l) use ($mode, $sessions): array {
                    $entry = $l['entry'];
                    $cover = $l['cover'];

                    return [
                        'id' => $entry->ulid,
                        'starts_at' => $entry->period?->starts_at,
                        'ends_at' => $entry->period?->ends_at,
                        'period' => $entry->period?->name,
                        'subject' => $entry->subject?->name,
                        'section' => ['id' => (string) $entry->section?->ulid, 'label' => (string) $entry->section?->label()],
                        // covering: I teach it instead of its teacher · covered: someone else teaches my lesson · cancelled: nobody does
                        'state' => match (true) {
                            $cover === null => 'own',
                            $cover->substitute_id === null => 'cancelled',
                            $l['mine'] => 'covering',
                            default => 'covered',
                        },
                        'covered_by' => $cover !== null && ! $l['mine'] ? $cover->substitute?->user?->name : null,
                        'attendance' => $mode === 'period' && ($cover === null || $l['mine']) && ($cover === null || $cover->substitute_id !== null),
                        'taken' => $mode === 'period' ? $this->taken($sessions, $entry->section_id, $entry->period_id) : null,
                    ];
                })->values()->all(),
        ]);
    }

    /**
     * My lessons today (also the ones someone else covers) and the lessons I cover, by time.
     *
     * @return Collection<int, array{entry: TimetableEntry, cover: Substitution|null, mine: bool}>
     */
    private function lessons(AcademicYear $year, string $date, int $me): Collection
    {
        $school = $this->context->get();

        if ($school === null || ! $this->features->enabled('timetable', $school)) {
            return collect();
        }

        $covers = Substitution::query()->with('substitute.user')->where('on_date', $date)->get()->keyBy('timetable_entry_id');
        $mineCovering = $covers->filter(fn (Substitution $s): bool => $s->substitute_id === $me)->keys();

        return TimetableEntry::query()->with(['period', 'subject', 'section.schoolClass'])
            ->where('academic_year_id', $year->id)
            ->where(fn ($q) => $q->where(fn ($own) => $own->where('weekday', Carbon::parse($date)->dayOfWeek)->where('teacher_id', $me))
                ->orWhereIn('id', $mineCovering))
            ->get()
            ->map(function (TimetableEntry $e) use ($covers, $me): array {
                $cover = $covers->get($e->id);

                return ['entry' => $e, 'cover' => $cover, 'mine' => $cover !== null && $cover->substitute_id === $me];
            })
            // By time; at the same time, the lesson I really teach before one I do not (cancelled or covered).
            ->sortBy(fn (array $l): string => $l['entry']->period?->starts_at.($l['cover'] !== null && ! $l['mine'] ? '1' : '0').$l['entry']->ulid)
            ->values();
    }

    /**
     * @param  Collection<int, AttendanceSession>  $sessions
     * @return array{done: bool, counts: array<string, int>|null}
     */
    private function taken(Collection $sessions, int $sectionId, int $slot): array
    {
        $session = $sessions->first(fn (AttendanceSession $s): bool => $s->section_id === $sectionId && $s->slot === $slot);

        return ['done' => $session !== null, 'counts' => $session === null ? null : $this->counts[$session->id]];
    }
}
