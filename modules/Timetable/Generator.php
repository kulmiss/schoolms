<?php

declare(strict_types=1);

namespace Modules\Timetable;

use App\Tenancy\CurrentSchool;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\SubjectRule;
use Modules\Timetable\Models\TeacherUnavailability;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Models\TimetableSetting;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds timetables automatically (D68). Pure rules, no outside service.
 *
 * Every lesson to place is a "unit": one or two periods long (a double), for one section,
 * with one subject and teacher, or with all electives of the class side by side.
 * Units are placed hardest first into the best free slot; this is tried several times
 * in different orders and the best try wins. The same input and seed always give the same result.
 */
final class Generator
{
    private const TRIES = 24;

    /** @var list<array{weekday: int, period: int, day: int, next: int|null}> slots; "next" = the slot right after (for doubles) */
    private array $slots = [];

    private int $days = 0;

    /** @var array<int, array<int, bool>> section id → slot → taken (lessons kept) */
    private array $sectionTaken = [];

    /** @var array<int, array<int, bool>> teacher id → slot → busy or unavailable */
    private array $teacherBlocked = [];

    /** @var array<int, array<int, bool>> teacher id → slot → busy with a kept lesson */
    private array $teacherBusy = [];

    /** @var array<int, array<int, int>> teacher id → day → lessons kept */
    private array $teacherDay = [];

    /** @var array<int, int> teacher id → lessons kept in the week */
    private array $teacherWeek = [];

    /** @var array<int, array<string, array<int, int>>> section id → subject key → day → lessons kept */
    private array $subjectDay = [];

    private int $maxDay = 6;

    private int $maxWeek = 30;

    public function __construct(private readonly CurrentSchool $context) {}

    /**
     * @param  list<Section>  $sections  the sections to build
     * @param  bool  $keep  keep their lessons already placed (and add only what is missing)
     * @return array{entries: list<array{section_id: int, weekday: int, period_id: int, subject_id: int, teacher_id: int|null}>, missing: list<array{section: string, subject: string, count: int, reason: string}>, placed: int, wanted: int, replaced: int}
     */
    public function build(AcademicYear $year, array $sections, bool $keep, int $seed): array
    {
        $this->load($year, $sections, $keep);
        $units = $this->units($year, $sections, $keep);
        $best = null;

        for ($try = 0; $try < self::TRIES; $try++) {
            $random = new Randomizer(new Mt19937($seed + $try));
            $result = $this->attempt($units, $random, $try);

            if ($best === null || $result['placedUnits'] > $best['placedUnits']) {
                $best = $result;
            }

            if ($result['missing'] === []) {
                break;
            }
        }

        $entries = $best['entries'];
        $wanted = array_sum(array_map(fn (array $u): int => $u['length'] * count($u['items']), $units));

        return [
            'entries' => $entries,
            'missing' => $best['missing'],
            'placed' => count($entries),
            'wanted' => $wanted,
            'replaced' => $keep ? 0 : TimetableEntry::query()->where('academic_year_id', $year->id)
                ->whereIn('section_id', array_map(fn (Section $s): int => $s->id, $sections))->count(),
        ];
    }

    /**
     * @param  list<Section>  $sections
     */
    private function load(AcademicYear $year, array $sections, bool $keep): void
    {
        $school = $this->context->get() ?? abort(403);
        $setting = TimetableSetting::query()->first();
        $this->maxDay = $setting->teacher_max_per_day ?? 6;
        $this->maxWeek = $setting->teacher_max_per_week ?? 30;

        // Slots: school days in week order, lesson periods in time order.
        $schedules = BellSchedule::query()->with('periods')->get();
        $this->slots = [];
        $slotOf = [];
        $day = 0;

        for ($i = 0; $i < 7; $i++) {
            $weekday = ($school->week_start + $i) % 7;
            $schedule = $schedules->first(fn (BellSchedule $s): bool => in_array($weekday, $s->weekdays, true));

            if ($schedule === null || in_array($weekday, $school->weekend_days ?? [], true)) {
                continue;
            }

            $periods = $schedule->periods->values();
            $first = count($this->slots);

            foreach ($periods as $index => $period) {
                if ($period->is_break) {
                    continue;
                }

                $following = $periods[$index + 1] ?? null;
                $slotOf[$weekday][$period->id] = count($this->slots);
                // A double needs the next period of the same day, with no break between (it becomes the next slot).
                $next = $following !== null && ! $following->is_break ? count($this->slots) + 1 : null;
                $this->slots[] = ['weekday' => $weekday, 'period' => $period->id, 'day' => $day, 'next' => $next];
            }

            if (count($this->slots) > $first) {
                $day++;
            }
        }

        $this->days = $day;
        $this->sectionTaken = $this->teacherBlocked = $this->teacherBusy = $this->teacherDay = $this->teacherWeek = $this->subjectDay = [];
        $chosen = array_map(fn (Section $s): int => $s->id, $sections);

        // Lessons that stay: other sections always; the chosen sections only when kept.
        $stay = TimetableEntry::query()->where('academic_year_id', $year->id)
            ->when(! $keep, fn ($q) => $q->whereNotIn('section_id', $chosen))->get();
        $electives = ClassSubject::query()->where('is_elective', true)->get()
            ->mapWithKeys(fn (ClassSubject $cs): array => [$cs->class_id.':'.$cs->subject_id => true])->all();
        $classOf = Section::query()->pluck('class_id', 'id')->all();

        foreach ($stay as $entry) {
            $slot = $slotOf[$entry->weekday][$entry->period_id] ?? null;

            if ($slot === null) {
                continue;
            }

            $d = $this->slots[$slot]['day'];
            $this->sectionTaken[$entry->section_id][$slot] = true;
            $key = isset($electives[($classOf[$entry->section_id] ?? 0).':'.$entry->subject_id]) ? 'electives' : 's'.$entry->subject_id;
            $this->subjectDay[$entry->section_id][$key][$d] = ($this->subjectDay[$entry->section_id][$key][$d] ?? 0) + 1;

            if ($entry->teacher_id !== null) {
                $this->teacherBusy[$entry->teacher_id][$slot] = true;
                $this->teacherDay[$entry->teacher_id][$d] = ($this->teacherDay[$entry->teacher_id][$d] ?? 0) + 1;
                $this->teacherWeek[$entry->teacher_id] = ($this->teacherWeek[$entry->teacher_id] ?? 0) + 1;
            }
        }

        foreach (TeacherUnavailability::query()->get() as $off) {
            foreach ($this->slots as $index => $slot) {
                if ($slot['weekday'] === $off->weekday && ($off->period_id === null || $off->period_id === $slot['period'])) {
                    $this->teacherBlocked[$off->membership_id][$index] = true;
                }
            }
        }
    }

    /**
     * The lessons still to place, as units.
     *
     * @param  list<Section>  $sections
     * @return list<array{section: int, label: string, key: string, items: list<array{subject: int, teacher: int|null, name: string}>, length: int, perDay: int}>
     */
    private function units(AcademicYear $year, array $sections, bool $keep): array
    {
        $units = [];

        foreach ($sections as $section) {
            $plan = ClassSubject::query()->with('subject')->where('class_id', $section->class_id)
                ->where('periods_per_week', '>', 0)->get()->filter(fn (ClassSubject $cs): bool => $cs->subject !== null);
            $rules = SubjectRule::query()->where('class_id', $section->class_id)->pluck('doubles', 'subject_id')->all();
            $existing = $keep ? TimetableEntry::query()->where('academic_year_id', $year->id)->where('section_id', $section->id)->get() : collect();
            $label = $section->label();

            foreach ($plan->where('is_elective', false) as $cs) {
                $total = (int) $cs->periods_per_week;
                $left = $total - $existing->where('subject_id', $cs->subject_id)->count();
                $doubles = min((int) ($rules[$cs->subject_id] ?? 0), intdiv(max(0, $left), 2));
                $item = ['subject' => $cs->subject_id, 'teacher' => $this->teacherFor($section, $cs->subject_id), 'name' => (string) $cs->subject?->name];
                $perDay = max(1, (int) ceil(($total - (int) ($rules[$cs->subject_id] ?? 0)) / max(1, $this->days)));

                for ($i = 0; $i < $left - $doubles; $i++) {
                    $units[] = ['section' => $section->id, 'label' => $label, 'key' => 's'.$cs->subject_id, 'items' => [$item], 'length' => $i < $doubles ? 2 : 1, 'perDay' => $perDay];
                }
            }

            // All electives of the class run side by side: one block per lesson.
            $electives = $plan->where('is_elective', true)->values();

            if ($electives->isNotEmpty()) {
                $total = (int) $electives->max('periods_per_week');
                $taken = $existing->filter(fn (TimetableEntry $e): bool => $electives->contains('subject_id', $e->subject_id))
                    ->map(fn (TimetableEntry $e): string => $e->weekday.':'.$e->period_id)->unique()->count();
                $items = array_values($electives->map(fn (ClassSubject $cs): array => ['subject' => $cs->subject_id, 'teacher' => $this->teacherFor($section, $cs->subject_id), 'name' => (string) $cs->subject?->name])->all());

                for ($i = 0; $i < $total - $taken; $i++) {
                    $units[] = ['section' => $section->id, 'label' => $label, 'key' => 'electives', 'items' => $items, 'length' => 1, 'perDay' => max(1, (int) ceil($total / max(1, $this->days)))];
                }
            }
        }

        return $units;
    }

    /** The teacher of a subject in a section: assigned for the subject, else for the whole section, else the class teacher. */
    private function teacherFor(Section $section, int $subjectId): ?int
    {
        $assignments = TeacherAssignment::query()->where('section_id', $section->id)->orderBy('id')->get();

        return $assignments->firstWhere('subject_id', $subjectId)->membership_id
            ?? $assignments->whereNull('subject_id')->first()->membership_id
            ?? $section->class_teacher_id;
    }

    /** @var list<array{section: int, label: string, key: string, items: list<array{subject: int, teacher: int|null, name: string}>, length: int, perDay: int}> */
    private array $u = [];

    /** @var array<int, array<int, int>> section → slot → unit index (-1 = a kept lesson) */
    private array $sectionAt = [];

    /** @var array<int, array<int, int>> teacher → slot → unit index (-1 = kept lesson) */
    private array $teacherAt = [];

    /** @var array<int, array<int, int>> */
    private array $tDay = [];

    /** @var array<int, int> */
    private array $tWeek = [];

    /** @var array<int, array<string, array<int, int>>> */
    private array $sDay = [];

    /** @var array<int, array<int, int>> section → day → lessons */
    private array $secDay = [];

    /** @var array<int, array{0: list<int>, 1: int}> unit index → [slots, day] */
    private array $placed = [];

    /**
     * One try: place units hardest first, each in its best slot; then repair what did not fit
     * by moving one lesson that is in the way.
     *
     * @param  list<array{section: int, label: string, key: string, items: list<array{subject: int, teacher: int|null, name: string}>, length: int, perDay: int}>  $units
     * @return array{entries: list<array{section_id: int, weekday: int, period_id: int, subject_id: int, teacher_id: int|null}>, missing: list<array{section: string, subject: string, count: int, reason: string}>, placedUnits: int}
     */
    private function attempt(array $units, Randomizer $random, int $try): array
    {
        $this->u = $units;
        $this->placed = [];
        $this->sectionAt = [];
        $this->teacherAt = [];
        $this->tDay = $this->teacherDay;
        $this->tWeek = $this->teacherWeek;
        $this->sDay = $this->subjectDay;
        $this->secDay = [];

        foreach ($this->sectionTaken as $sid => $slots) {
            foreach (array_keys($slots) as $slot) {
                $this->sectionAt[$sid][$slot] = -1;
                $d = $this->slots[$slot]['day'];
                $this->secDay[$sid][$d] = ($this->secDay[$sid][$d] ?? 0) + 1;
            }
        }

        foreach ($this->teacherBusy as $t => $slots) {
            foreach (array_keys($slots) as $slot) {
                $this->teacherAt[$t][$slot] = -1;
            }
        }

        // Hardest first: doubles, then many teachers, then busy teachers. Later tries shuffle more.
        $load = [];

        foreach ($units as $u) {
            foreach ($u['items'] as $item) {
                if ($item['teacher'] !== null) {
                    $load[$item['teacher']] = ($load[$item['teacher']] ?? 0) + $u['length'];
                }
            }
        }

        $order = array_keys($units);
        $noise = array_map(fn (): int => $random->getInt(0, 1000), $order);
        $hard = fn (array $u): int => $u['length'] * 1000 + count($u['items']) * 100
            + max([0, ...array_map(fn (array $i): int => $i['teacher'] === null ? 0 : ($load[$i['teacher']] ?? 0), $u['items'])]);
        usort($order, function (int $a, int $b) use ($units, $noise, $hard, $try): int {
            $diff = $hard($units[$b]) - $hard($units[$a]);

            return $try === 0 || abs($diff) >= 100 ? ($diff ?: $noise[$a] <=> $noise[$b]) : $noise[$a] <=> $noise[$b];
        });

        $failed = [];

        foreach ($order as $index) {
            $best = $this->bestSpot($index, $random);

            if ($best === null) {
                $failed[] = $index;
            } else {
                $this->place($index, $best[0], $best[1]);
            }
        }

        // Repair: up to two rounds.
        for ($round = 0; $round < 2 && $failed !== []; $round++) {
            $still = [];

            foreach ($failed as $index) {
                if (! $this->repair($index, $random)) {
                    $still[] = $index;
                }
            }

            $failed = $still;
        }

        $entries = [];

        foreach ($this->placed as $index => [$cells]) {
            $u = $units[$index];

            foreach ($cells as $cell) {
                foreach ($u['items'] as $item) {
                    $entries[] = [
                        'section_id' => $u['section'],
                        'weekday' => $this->slots[$cell]['weekday'],
                        'period_id' => $this->slots[$cell]['period'],
                        'subject_id' => $item['subject'],
                        'teacher_id' => $item['teacher'],
                    ];
                }
            }
        }

        $why = array_map(fn (int $index): array => ['unit' => $units[$index], 'why' => $this->reason($index)], $failed);

        return ['entries' => $entries, 'missing' => $this->summarize($why), 'placedUnits' => count($this->placed)];
    }

    /**
     * @return list<int>
     */
    private function teachersOf(int $index): array
    {
        return array_values(array_filter(array_map(fn (array $i): ?int => $i['teacher'], $this->u[$index]['items'])));
    }

    /**
     * The slots a unit would use starting at a slot (null = a double cannot start there).
     *
     * @return list<int>|null
     */
    private function cellsAt(int $index, int $slot): ?array
    {
        if ($this->u[$index]['length'] === 1) {
            return [$slot];
        }

        $next = $this->slots[$slot]['next'];

        return $next === null ? null : [$slot, $next];
    }

    /**
     * Free for this unit: section and teachers free, teachers available, limits and spread kept.
     *
     * @param  list<int>  $cells
     */
    private function fits(int $index, array $cells, int $day): bool
    {
        $u = $this->u[$index];

        if (($this->sDay[$u['section']][$u['key']][$day] ?? 0) >= $u['perDay']) {
            return false;
        }

        foreach ($cells as $cell) {
            if (isset($this->sectionAt[$u['section']][$cell])) {
                return false;
            }
        }

        foreach ($this->teachersOf($index) as $t) {
            foreach ($cells as $cell) {
                if (isset($this->teacherAt[$t][$cell]) || isset($this->teacherBlocked[$t][$cell])) {
                    return false;
                }
            }

            if (($this->tDay[$t][$day] ?? 0) + $u['length'] > $this->maxDay || ($this->tWeek[$t] ?? 0) + $u['length'] > $this->maxWeek) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>|null  $avoid  slots not to use (where the unit was before)
     * @return array{0: list<int>, 1: int}|null
     */
    private function bestSpot(int $index, Randomizer $random, ?array $avoid = null): ?array
    {
        $u = $this->u[$index];
        $teachers = $this->teachersOf($index);
        $best = null;

        foreach ($this->slots as $slot => $info) {
            $cells = $this->cellsAt($index, $slot);

            if ($cells === null || $cells === $avoid) {
                continue;
            }

            $d = $info['day'];

            if (! $this->fits($index, $cells, $d)) {
                continue;
            }

            // Lower is better: spread the section's day, then the teachers' days; noise breaks ties.
            $score = ($this->secDay[$u['section']][$d] ?? 0) * 100
                + array_sum(array_map(fn (int $t): int => $this->tDay[$t][$d] ?? 0, $teachers)) * 10
                + $random->getInt(0, 9);

            if ($best === null || $score < $best[2]) {
                $best = [$cells, $d, $score];
            }
        }

        return $best === null ? null : [$best[0], $best[1]];
    }

    /**
     * @param  list<int>  $cells
     */
    private function place(int $index, array $cells, int $day): void
    {
        $u = $this->u[$index];
        $this->placed[$index] = [$cells, $day];
        $this->sDay[$u['section']][$u['key']][$day] = ($this->sDay[$u['section']][$u['key']][$day] ?? 0) + 1;

        foreach ($cells as $cell) {
            $this->sectionAt[$u['section']][$cell] = $index;
            $this->secDay[$u['section']][$day] = ($this->secDay[$u['section']][$day] ?? 0) + 1;

            foreach ($this->teachersOf($index) as $t) {
                $this->teacherAt[$t][$cell] = $index;
                $this->tDay[$t][$day] = ($this->tDay[$t][$day] ?? 0) + 1;
                $this->tWeek[$t] = ($this->tWeek[$t] ?? 0) + 1;
            }
        }
    }

    private function unplace(int $index): void
    {
        [$cells, $day] = $this->placed[$index];
        $u = $this->u[$index];
        unset($this->placed[$index]);
        $this->sDay[$u['section']][$u['key']][$day]--;

        foreach ($cells as $cell) {
            unset($this->sectionAt[$u['section']][$cell]);
            $this->secDay[$u['section']][$day]--;

            foreach ($this->teachersOf($index) as $t) {
                unset($this->teacherAt[$t][$cell]);
                $this->tDay[$t][$day]--;
                $this->tWeek[$t]--;
            }
        }
    }

    /**
     * A unit that did not fit: find a start where exactly one movable lesson is in the way,
     * move that lesson somewhere else, and take its place.
     */
    private function repair(int $index, Randomizer $random): bool
    {
        $u = $this->u[$index];

        foreach ($this->slots as $slot => $info) {
            $cells = $this->cellsAt($index, $slot);

            if ($cells === null) {
                continue;
            }

            $blockers = [];

            foreach ($cells as $cell) {
                if (isset($this->sectionAt[$u['section']][$cell])) {
                    $blockers[] = $this->sectionAt[$u['section']][$cell];
                }

                foreach ($this->teachersOf($index) as $t) {
                    if (isset($this->teacherBlocked[$t][$cell])) {
                        continue 3;
                    }

                    if (isset($this->teacherAt[$t][$cell])) {
                        $blockers[] = $this->teacherAt[$t][$cell];
                    }
                }
            }

            $blockers = array_values(array_unique($blockers));

            if (count($blockers) !== 1 || $blockers[0] < 0) {
                continue;
            }

            $other = $blockers[0];
            [$oldCells, $oldDay] = $this->placed[$other];
            $this->unplace($other);

            if ($this->fits($index, $cells, $info['day'])) {
                $this->place($index, $cells, $info['day']);
                $move = $this->bestSpot($other, $random, $oldCells);

                if ($move !== null) {
                    $this->place($other, $move[0], $move[1]);

                    return true;
                }

                $this->unplace($index);
            }

            $this->place($other, $oldCells, $oldDay);
        }

        return false;
    }

    /** Why a unit does not fit (for the message). */
    private function reason(int $index): string
    {
        $u = $this->u[$index];
        $teachers = $this->teachersOf($index);
        $why = 'no_slot';

        foreach ($this->slots as $slot => $info) {
            $cells = $this->cellsAt($index, $slot);

            if ($cells === null) {
                continue;
            }

            $d = $info['day'];

            if (($this->sDay[$u['section']][$u['key']][$d] ?? 0) >= $u['perDay']) {
                $why = $why === 'no_slot' ? 'spread' : $why;

                continue;
            }

            foreach ($teachers as $t) {
                if (($this->tDay[$t][$d] ?? 0) + $u['length'] > $this->maxDay || ($this->tWeek[$t] ?? 0) + $u['length'] > $this->maxWeek) {
                    $why = 'teacher_limit';
                }

                foreach ($cells as $cell) {
                    if (! isset($this->sectionAt[$u['section']][$cell]) && (isset($this->teacherAt[$t][$cell]) || isset($this->teacherBlocked[$t][$cell])) && $why !== 'teacher_limit') {
                        $why = 'teacher_busy';
                    }
                }
            }
        }

        return $why;
    }

    /**
     * Lessons that did not fit, grouped by section and subject, with the main reason.
     *
     * @param  list<array{unit: array{section: int, label: string, key: string, items: list<array{subject: int, teacher: int|null, name: string}>, length: int, perDay: int}, why: string}>  $failed
     * @return list<array{section: string, subject: string, count: int, reason: string}>
     */
    private function summarize(array $failed): array
    {
        $out = [];

        foreach ($failed as $f) {
            $u = $f['unit'];
            $name = implode(' / ', array_map(fn (array $i): string => $i['name'], $u['items']));
            $key = $u['label'].'|'.$name;
            $out[$key] ??= ['section' => $u['label'], 'subject' => $name, 'count' => 0, 'reason' => match ($f['why']) {
                'teacher_busy' => (string) __('The teacher is busy or not available at the free times.'),
                'teacher_limit' => (string) __('The teacher already has the most lessons a day or a week.'),
                'spread' => (string) __('Not enough days to spread this subject.'),
                default => (string) __('The class has no free period left.'),
            }];
            $out[$key]['count'] += $u['length'];
        }

        return array_values($out);
    }
}
