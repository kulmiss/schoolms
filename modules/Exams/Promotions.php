<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Exams\Models\PromotionItem;
use Modules\Exams\Models\PromotionRun;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Promotion at year end (brief, D81). The office starts a run from one year to the next;
 * each student gets a suggestion from the pass rules — move up, repeat, or finish (the
 * last class) — which the office reviews before saving. Saving puts everyone in their
 * new-year section (with the electives the new class offers), and finishers become alumni.
 */
final class Promotions
{
    /** How long one round of preparing the list may take, in seconds. */
    public const ROUND_SECONDS = 8.0;

    /** KG, primary and secondary are one ladder; centre levels (tuition, language…) stand alone. */
    private const SCHOOL_LADDER = ['kg', 'primary', 'secondary'];

    /** @var array<int, SchoolClass>|null */
    private ?array $ladderCache = null;

    /** @var array<int, list<Section>>|null class id => its sections, by name */
    private ?array $sectionCache = null;

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly Results $results,
        private readonly SchoolSettings $settings,
    ) {}

    public function start(User $user, AcademicYear $from, AcademicYear $to): PromotionRun
    {
        if ($from->isArchived() || $to->isArchived()) {
            throw ValidationException::withMessages(['year' => __('This school year is archived. You can look, not change.')]);
        }

        if ($to->starts_on->toDateString() <= $from->starts_on->toDateString()) {
            throw ValidationException::withMessages(['to' => __('Choose a later year to move the students into.')]);
        }

        $existing = PromotionRun::query()->where('from_year_id', $from->id)->first();

        if ($existing !== null) {
            return $existing->status === 'done'
                ? throw ValidationException::withMessages(['from' => __('The students of this year were already moved up.')])
                : $existing;
        }

        try {
            // The list itself is made class by class with prepare(), so no request runs too long.
            return PromotionRun::query()->create(['from_year_id' => $from->id, 'to_year_id' => $to->id, 'status' => 'preparing',
                'created_by' => $this->access->membership($user)?->id]);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException((string) __('Someone started this at the same time. Reload the page.'));
        }
    }

    /**
     * Makes the list for more classes, for about $seconds (at least one class each time).
     * The run becomes a draft when every student of the year has a line.
     *
     * @return array{done: int, total: int}
     */
    public function prepare(PromotionRun $run, float $seconds = self::ROUND_SECONDS): array
    {
        $from = AcademicYear::query()->findOrFail($run->from_year_id);
        $roll = $this->roll($from);

        if ($run->status === 'preparing') {
            $started = microtime(true);
            $rules = $this->rules();
            // Deleted sections too, so nobody silently drops out of the list.
            $sections = Section::query()->withTrashed()->with('schoolClass')->get()->keyBy('id');
            $have = PromotionItem::query()->where('promotion_run_id', $run->id)->pluck('student_id')->flip();
            $todo = $roll->filter(fn (Enrollment $e): bool => ! $have->has($e->student_id))->groupBy('section_id');
            $did = 0;

            foreach ($todo as $sectionId => $enrollments) {
                if ($did > 0 && microtime(true) - $started >= $seconds) {
                    break;
                }

                $section = $sections->get($sectionId) ?? throw new \LogicException('An enrolment without its section.');

                try {
                    DB::transaction(fn () => $this->prepareSection($run, $from, $section, $enrollments, $rules));
                } catch (UniqueConstraintViolationException) {
                    // Another round made this class at the same moment.
                }

                $did++;
            }

            $have = PromotionItem::query()->where('promotion_run_id', $run->id)->pluck('student_id')->flip();

            if ($roll->every(fn (Enrollment $e): bool => $have->has($e->student_id))
                && PromotionRun::query()->whereKey($run->id)->where('status', 'preparing')->update(['status' => 'draft']) === 1) {
                $run->status = 'draft';
                $to = AcademicYear::query()->find($run->to_year_id);
                $this->activity->record('promotion.started', ['type' => 'promotion', 'id' => $run->ulid, 'label' => $from->name.' → '.($to->name ?? '')]);
            }
        }

        return ['done' => PromotionItem::query()->where('promotion_run_id', $run->id)->count(), 'total' => $roll->count()];
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @param  array{pass_mark: float, max_failed: int|null, must_pass: list<string>}  $rules
     */
    private function prepareSection(PromotionRun $run, AcademicYear $from, Section $section, Collection $enrollments, array $rules): void
    {
        $year = $this->results->year($from, $section);
        $result = [];

        foreach ($year['rows'] as $row) {
            $result[$row['student']['id']] = $row;
        }

        $subjects = array_column($year['subjects'], 'name', 'id');
        $targets = $this->defaults($section);

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student ?? throw new \LogicException('An enrolment without its student.');
            $row = $result[$student->ulid] ?? null;
            [$suggestion, $reason] = $this->suggest($row, (bool) $year['words'], $subjects, $rules);
            $suggestion = $suggestion === 'promote' && $targets['promote'] === null ? 'finish' : $suggestion;

            PromotionItem::query()->create([
                'promotion_run_id' => $run->id, 'student_id' => $student->id, 'from_section_id' => $section->id,
                'average' => $row === null || $row['average'] === null ? null : number_format((float) $row['average'], 2, '.', ''),
                'failed' => (int) ($row['failed'] ?? 0), 'reason' => $reason,
                'suggestion' => $suggestion, 'decision' => $suggestion,
                'to_section_id' => $targets[$suggestion] ?? null,
            ]);
        }
    }

    /**
     * The office's choice for one or more students (decision and new section).
     *
     * @param  Collection<int, PromotionItem>  $items
     */
    public function decide(PromotionRun $run, Collection $items, string $decision, ?Section $section): void
    {
        $this->draft($run);
        $sectionId = null;

        if (in_array($decision, ['promote', 'repeat'], true)) {
            $sectionId = $section === null ? throw ValidationException::withMessages(['section' => __('Choose the new section.')]) : $section->id;
        }

        foreach ($items->pluck('id')->chunk(500) as $ids) {
            PromotionItem::query()->whereIn('id', $ids->all())->update(['decision' => $decision, 'to_section_id' => $sectionId]);
        }
    }

    /**
     * How full each new section will be: already in it in the new year, plus this run.
     *
     * @return list<array{section: Section, planned: int, capacity: int|null}>
     */
    public function fill(PromotionRun $run): array
    {
        $planned = PromotionItem::query()->where('promotion_run_id', $run->id)->whereIn('decision', ['promote', 'repeat'])
            ->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))
            ->whereNotNull('to_section_id')->selectRaw('to_section_id, count(*) as n')->groupBy('to_section_id')->pluck('n', 'to_section_id');
        $already = Enrollment::query()->where('academic_year_id', $run->to_year_id)->whereNull('ends_on')
            ->whereNotIn('student_id', PromotionItem::query()->where('promotion_run_id', $run->id)->select('student_id'))
            ->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id');
        $ids = $planned->keys()->merge($already->keys())->unique()->all();

        return array_values(Section::query()->with('schoolClass')->whereIn('id', $ids)->get()
            ->sortBy(fn (Section $s): string => sprintf('%05d %s %s', $s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name))
            ->map(fn (Section $s): array => ['section' => $s, 'planned' => (int) ($planned->get($s->id) ?? 0) + (int) ($already->get($s->id) ?? 0),
                'capacity' => $s->capacity])->all());
    }

    /**
     * Saves the run: new-year sections, alumni and leavers. All or nothing.
     *
     * @return array{promoted: int, repeating: int, finished: int, left: int, skipped: int}
     */
    public function apply(User $user, PromotionRun $run): array
    {
        $this->draft($run);
        $from = AcademicYear::query()->findOrFail($run->from_year_id);
        $to = AcademicYear::query()->findOrFail($run->to_year_id);

        foreach ($this->fill($run) as $row) {
            if ($row['capacity'] !== null && $row['planned'] > $row['capacity']) {
                throw ValidationException::withMessages(['capacity' => __(':section would have :count students (room for :max).', [
                    'section' => $row['section']->label(), 'count' => $row['planned'], 'max' => $row['capacity']])]);
            }
        }

        $end = $from->ends_on->toDateString();

        return DB::transaction(function () use ($user, $run, $from, $to, $end): array {
            // Two saves at the same moment: the second waits here, then sees "already done".
            $this->draft(PromotionRun::query()->lockForUpdate()->findOrFail($run->id));
            $items = PromotionItem::query()->with('toSection.schoolClass')->where('promotion_run_id', $run->id)->get();
            $active = Student::query()->where('status', 'active')->whereIn('id', PromotionItem::query()->where('promotion_run_id', $run->id)->select('student_id'))
                ->pluck('id')->flip();
            // Left the school after the list was made: nothing to do.
            $items = $items->filter(fn (PromotionItem $i): bool => $active->has($i->student_id))->values();
            $counts = ['promoted' => 0, 'repeating' => 0, 'finished' => 0, 'left' => 0,
                'skipped' => PromotionItem::query()->where('promotion_run_id', $run->id)->count() - $items->count()];

            foreach ($items->where('decision', 'promote')->merge($items->where('decision', 'repeat')) as $item) {
                $section = $item->toSection;

                if ($section === null || $section->trashed() || $section->schoolClass === null || $section->schoolClass->trashed()) {
                    $name = Student::query()->find($item->student_id)?->fullName() ?? '';

                    throw ValidationException::withMessages(['section' => __(':name: choose the new section.', ['name' => $name])]);
                }
            }

            $ids = $items->pluck('student_id')->all();

            foreach (array_chunk($ids, 500) as $chunk) {
                Enrollment::query()->where('academic_year_id', $from->id)->whereNull('ends_on')->whereIn('student_id', $chunk)->update(['ends_on' => $end]);
            }

            // Already put in a new-year section by hand: keep the office's choice.
            $placed = [];

            foreach (array_chunk($ids, 500) as $chunk) {
                $placed += Enrollment::query()->where('academic_year_id', $to->id)->whereNull('ends_on')->whereIn('student_id', $chunk)
                    ->pluck('student_id')->flip()->all();
            }

            $items = $items->reject(fn (PromotionItem $i): bool => isset($placed[$i->student_id]))->values();
            $counts['skipped'] += count($placed);

            foreach (['finish' => 'alumni', 'leave' => 'left'] as $decision => $status) {
                $this->leaveAll(array_values($items->where('decision', $decision)->map(fn (PromotionItem $i): int => $i->student_id)->all()), $end, $status,
                    $decision === 'finish' ? (string) __('Finished school') : (string) __('Left at the end of the year'));
            }

            $this->placeAll($items->whereIn('decision', ['promote', 'repeat'])->values(), $from, $to);

            $counts['promoted'] = $items->where('decision', 'promote')->count();
            $counts['repeating'] = $items->where('decision', 'repeat')->count();
            $counts['finished'] = $items->where('decision', 'finish')->count();
            $counts['left'] = $items->where('decision', 'leave')->count();

            $run->update(['status' => 'done', 'done_by' => $this->access->membership($user)?->id, 'done_at' => now()]);
            $this->activity->record('promotion.done', ['type' => 'promotion', 'id' => $run->ulid, 'label' => $from->name.' → '.$to->name],
                array_map(fn (int $n): array => ['new' => $n], $counts));

            return $counts;
        });
    }

    /**
     * Finishers and leavers, in bulk: every open place ends on the last day of the year
     * (a place that starts later never really happened), the student gets the new status.
     *
     * @param  list<int>  $ids
     */
    private function leaveAll(array $ids, string $end, string $status, string $reason): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            Enrollment::query()->whereIn('student_id', $chunk)->whereNull('ends_on')->where('starts_on', '<=', $end)->update(['ends_on' => $end]);
            Enrollment::query()->whereIn('student_id', $chunk)->whereNull('ends_on')->update(['ends_on' => DB::raw('starts_on')]);
            Student::query()->whereIn('id', $chunk)->where('admitted_on', '<=', $end)->update(['status' => $status, 'left_on' => $end, 'left_reason' => $reason]);
            Student::query()->whereIn('id', $chunk)->where('admitted_on', '>', $end)
                ->update(['status' => $status, 'left_on' => DB::raw('admitted_on'), 'left_reason' => $reason]);
        }
    }

    /**
     * New-year places from the first day of the new year, in bulk, with the electives of
     * the old year that the new class also offers.
     *
     * @param  Collection<int, PromotionItem>  $items
     */
    private function placeAll(Collection $items, AcademicYear $from, AcademicYear $to): void
    {
        $schoolId = $to->school_id;
        $now = now();
        $startsOn = $to->starts_on->toDateString();
        $rows = $items->map(fn (PromotionItem $i): array => ['school_id' => $schoolId, 'student_id' => $i->student_id, 'academic_year_id' => $to->id,
            'section_id' => $i->to_section_id, 'branch_id' => $i->toSection?->branch_id, 'starts_on' => $startsOn, 'ends_on' => null,
            'created_at' => $now, 'updated_at' => $now])->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            Enrollment::query()->insert($chunk);
        }

        $classOf = $items->mapWithKeys(fn (PromotionItem $i): array => [$i->student_id => $i->toSection?->class_id])->all();
        $offered = [];

        foreach (ClassSubject::query()->where('is_elective', true)->whereIn('class_id', array_unique(array_filter($classOf)))
            ->whereIn('subject_id', Subject::query()->select('id'))->get(['class_id', 'subject_id']) as $cs) {
            $offered[$cs->class_id][$cs->subject_id] = true;
        }

        $carry = [];

        foreach (array_chunk(array_keys($classOf), 500) as $chunk) {
            $already = StudentSubject::query()->where('academic_year_id', $to->id)->whereIn('student_id', $chunk)->get(['student_id', 'subject_id'])
                ->mapWithKeys(fn (StudentSubject $s): array => [$s->student_id.':'.$s->subject_id => true])->all();

            foreach (StudentSubject::query()->where('academic_year_id', $from->id)->whereIn('student_id', $chunk)->get(['student_id', 'subject_id']) as $taken) {
                if (isset($offered[$classOf[$taken->student_id] ?? 0][$taken->subject_id]) && ! isset($already[$taken->student_id.':'.$taken->subject_id])) {
                    $carry[] = ['school_id' => $schoolId, 'student_id' => $taken->student_id, 'subject_id' => $taken->subject_id,
                        'academic_year_id' => $to->id, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($carry, 500) as $chunk) {
            StudentSubject::query()->insert($chunk);
        }
    }

    /**
     * @return array{pass_mark: float, max_failed: int|null, must_pass: list<string>}
     */
    public function rules(): array
    {
        $max = $this->settings->get('exams.max_failed_subjects');
        $must = $this->settings->get('exams.must_pass');

        return [
            'pass_mark' => (float) $this->settings->get('exams.pass_mark'),
            'max_failed' => is_numeric($max) ? (int) $max : null,
            'must_pass' => is_array($must) ? array_values(array_map(strval(...), $must)) : [],
        ];
    }

    /**
     * Each class's next class (none for the last one: those students finish).
     *
     * @return array<int, SchoolClass>
     */
    public function ladder(): array
    {
        // Level first (KG before primary before secondary), then the school's own order, then
        // the name read naturally ("Grade 2" before "Grade 10": new classes all start with sort 0).
        $rank = array_flip(self::SCHOOL_LADDER);
        $classes = SchoolClass::query()->get()->sort(fn (SchoolClass $a, SchoolClass $b): int => [$rank[$a->level] ?? 99, $a->sort]
            <=> [$rank[$b->level] ?? 99, $b->sort] ?: (strnatcasecmp($a->name, $b->name) ?: $a->id <=> $b->id))->values();
        $next = [];
        $chains = $classes->groupBy(fn (SchoolClass $c): string => in_array($c->level, self::SCHOOL_LADDER, true) ? 'school' : $c->level);

        foreach ($chains as $chain) {
            $previous = null;

            foreach ($chain as $class) {
                if ($previous !== null) {
                    $next[$previous->id] = $class;
                }

                $previous = $class;
            }
        }

        return $next;
    }

    /**
     * @param  array<string, mixed>|null  $row
     * @param  array<string, string>  $subjects  id => name
     * @param  array{pass_mark: float, max_failed: int|null, must_pass: list<string>}  $rules
     * @return array{0: string, 1: string|null} suggestion and why
     */
    private function suggest(?array $row, bool $words, array $subjects, array $rules): array
    {
        if ($row === null || (! $words && $row['average'] === null)) {
            return ['promote', (string) __('No results: please check.')];
        }

        foreach ($rules['must_pass'] as $subjectId) {
            if (($row['cells'][$subjectId]['pass'] ?? null) === false) {
                return ['repeat', (string) __('Failed :subject (must pass).', ['subject' => $subjects[$subjectId] ?? ''])];
            }
        }

        if (! $words && (float) $row['average'] < $rules['pass_mark']) {
            return ['repeat', (string) __('Average :average% is below the pass mark (:pass%).', [
                'average' => (float) $row['average'], 'pass' => $rules['pass_mark']])];
        }

        if ($rules['max_failed'] !== null && (int) $row['failed'] > $rules['max_failed']) {
            return ['repeat', (string) __(':count failed subjects (at most :max allowed).', ['count' => (int) $row['failed'], 'max' => $rules['max_failed']])];
        }

        return ['promote', null];
    }

    /**
     * Where a student of this section goes by default: the next class (promote) or the same
     * class (repeat), in the section with the same name when there is one, otherwise the
     * first section. promote is null in the last class.
     *
     * @return array{promote: int|null, repeat: int|null}
     */
    public function defaults(Section $from): array
    {
        $this->ladderCache ??= $this->ladder();
        if ($this->sectionCache === null) {
            $this->sectionCache = [];

            foreach (Section::query()->orderBy('name')->orderBy('id')->get(['id', 'class_id', 'name']) as $section) {
                $this->sectionCache[$section->class_id][] = $section;
            }
        }

        $byClass = $this->sectionCache;
        $pick = function (?int $classId) use ($from, $byClass): ?int {
            $options = $classId === null ? [] : $byClass[$classId] ?? [];

            foreach ($options as $option) {
                if ($option->name === $from->name) {
                    return $option->id;
                }
            }

            return ($options[0] ?? null)?->id;
        };

        return ['promote' => $pick($this->ladderCache[$from->class_id]->id ?? null), 'repeat' => $pick($from->class_id)];
    }

    /**
     * The last enrolment of every active student in the year (one per student).
     *
     * @return Collection<int, Enrollment>
     */
    private function roll(AcademicYear $year): Collection
    {
        return Enrollment::query()->with('student')->where('academic_year_id', $year->id)
            ->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))
            ->orderBy('starts_on')->orderBy('id')->get()
            ->keyBy('student_id')->values();
    }

    private function draft(PromotionRun $run): void
    {
        if ($run->status === 'preparing') {
            throw ValidationException::withMessages(['run' => __('The list is still being made. Wait until it is ready.')]);
        }

        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => __('These students were already moved up.')]);
        }
    }
}
