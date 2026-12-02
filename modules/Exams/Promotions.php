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
use Modules\Students\Enrollments;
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
    /** KG, primary and secondary are one ladder; centre levels (tuition, language…) stand alone. */
    private const SCHOOL_LADDER = ['kg', 'primary', 'secondary'];

    /** @var array<int, SchoolClass>|null */
    private ?array $ladderCache = null;

    /** @var array<int, list<Section>>|null class id => its sections, by name */
    private ?array $sectionCache = null;

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly Enrollments $enrollments,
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

        $rules = $this->rules();
        // Deleted sections too, so nobody silently drops out of the list.
        $sections = Section::query()->withTrashed()->with('schoolClass')->get()->keyBy('id');
        $rows = $this->roll($from);

        try {
            return DB::transaction(function () use ($user, $from, $to, $rows, $sections, $rules): PromotionRun {
                $run = PromotionRun::query()->create(['from_year_id' => $from->id, 'to_year_id' => $to->id, 'status' => 'draft',
                    'created_by' => $this->access->membership($user)?->id]);
                $bySection = $rows->groupBy('section_id');

                foreach ($bySection as $sectionId => $students) {
                    $section = $sections->get($sectionId);

                    if ($section === null) {
                        continue;
                    }

                    $year = $this->results->year($from, $section);
                    $result = [];

                    foreach ($year['rows'] as $row) {
                        $result[$row['student']['id']] = $row;
                    }

                    $subjects = array_column($year['subjects'], 'name', 'id');

                    foreach ($students as $enrollment) {
                        $student = $enrollment->student ?? throw new \LogicException('An enrolment without its student.');
                        $row = $result[$student->ulid] ?? null;
                        [$suggestion, $reason] = $this->suggest($row, (bool) $year['words'], $subjects, $rules);
                        $targets = $this->defaults($section);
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

                $this->activity->record('promotion.started', ['type' => 'promotion', 'id' => $run->ulid, 'label' => $from->name.' → '.$to->name]);

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException((string) __('Someone started this at the same time. Reload the page.'));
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

        foreach ($items as $item) {
            $item->update(['decision' => $decision, 'to_section_id' => $sectionId]);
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

        $counts = ['promoted' => 0, 'repeating' => 0, 'finished' => 0, 'left' => 0, 'skipped' => 0];
        $end = $from->ends_on->toDateString();

        DB::transaction(function () use ($user, $run, $from, $to, $end, &$counts): void {
            // Two saves at the same moment: the second waits here, then sees "already done".
            $this->draft(PromotionRun::query()->lockForUpdate()->findOrFail($run->id));
            $items = PromotionItem::query()->with(['student', 'toSection.schoolClass'])->where('promotion_run_id', $run->id)->lockForUpdate()->get();

            $this->activity->quietly(function () use ($items, $from, $to, $end, &$counts): void {
                foreach ($items as $item) {
                    $student = $item->student;

                    // Left the school after the run was started: nothing to do.
                    if ($student === null || $student->status !== 'active') {
                        $counts['skipped']++;

                        continue;
                    }

                    Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $from->id)->whereNull('ends_on')
                        ->update(['ends_on' => $end]);

                    // Already put in a new-year section by hand: keep the office's choice.
                    if (Enrollments::open($student, $to) !== null) {
                        $counts['skipped']++;

                        continue;
                    }

                    if ($item->decision === 'finish' || $item->decision === 'leave') {
                        $this->enrollments->endAll($student, $end);
                        $student->update(['status' => $item->decision === 'finish' ? 'alumni' : 'left', 'left_on' => max($end, $student->admitted_on->toDateString()),
                            'left_reason' => $item->decision === 'finish' ? __('Finished school') : __('Left at the end of the year')]);
                        $counts[$item->decision === 'finish' ? 'finished' : 'left']++;

                        continue;
                    }

                    $section = $item->toSection;

                    if ($section === null || $section->trashed()) {
                        throw ValidationException::withMessages(['section' => __(':name: choose the new section.', ['name' => $student->fullName()])]);
                    }

                    $this->enrollments->enroll($student, $section, $to, $to->starts_on->toDateString());
                    $this->carryElectives($student, $from, $to, $section);
                    $counts[$item->decision === 'promote' ? 'promoted' : 'repeating']++;
                }
            });

            $run->update(['status' => 'done', 'done_by' => $this->access->membership($user)?->id, 'done_at' => now()]);
            $this->activity->record('promotion.done', ['type' => 'promotion', 'id' => $run->ulid, 'label' => $from->name.' → '.$to->name],
                array_map(fn (int $n): array => ['new' => $n], $counts));
        });

        return $counts;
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

    /** Electives of the old year that the new class also offers. */
    private function carryElectives(Student $student, AcademicYear $from, AcademicYear $to, Section $section): void
    {
        $offered = ClassSubject::query()->where('class_id', $section->class_id)->where('is_elective', true)->pluck('subject_id')->all();
        $taken = StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $from->id)
            ->whereIn('subject_id', $offered)->whereIn('subject_id', Subject::query()->select('id'))->pluck('subject_id');

        foreach ($taken as $subjectId) {
            StudentSubject::query()->firstOrCreate(['student_id' => $student->id, 'subject_id' => $subjectId, 'academic_year_id' => $to->id]);
        }
    }

    private function draft(PromotionRun $run): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => __('These students were already moved up.')]);
        }
    }
}
