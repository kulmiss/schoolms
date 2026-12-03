<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Features\Features;
use App\Models\School;
use App\Models\User;
use App\Schools\SchoolBrand;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Attendance\Reports as AttendanceReports;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\GradeBand;
use Modules\Exams\Models\ReportCard;
use Modules\Students\Models\Student;

/**
 * Report cards of a section for a term or a year.
 *
 * 1. Prepare (all exams of the period published): a draft per student, with a suggested
 *    comment. 2. The class teacher changes the comments. 3. The principal approves: what
 *    the card shows is frozen. 4. The principal publishes; parents are told in Phase 6.
 */
final class ReportCards
{
    /** @var array<string, array<string, mixed>> results worked out once per request */
    private array $cache = [];

    /** @var array<string, mixed> things every card of a section shares */
    private array $memos = [];

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly CommentWriter $writer,
        private readonly CurrentSchool $context,
        private readonly Features $features,
        private readonly Grading $grading,
        private readonly Results $results,
        private readonly SchoolBrand $brand,
        private readonly SchoolSettings $settings,
        private readonly ExamNotices $notices,
    ) {}

    public static function period(?Term $term): string
    {
        return $term === null ? ReportCard::YEAR : $term->ulid;
    }

    /**
     * @return Collection<int, ReportCard>
     */
    public function cards(Section $section, AcademicYear $year, ?Term $term): Collection
    {
        return ReportCard::query()->with('student')->where('section_id', $section->id)->where('academic_year_id', $year->id)
            ->where('period', self::period($term))->get()
            ->sortBy(fn (ReportCard $c): string => mb_strtolower($c->student === null ? '' : $c->student->last_name.' '.$c->student->first_name))->values();
    }

    public function mayComment(User $user, Section $section): bool
    {
        $membership = $this->access->membership($user);

        return $this->access->can($user, 'exams.manage', $section->branch_id)
            || $membership !== null && $section->class_teacher_id === $membership->id && $this->access->can($user, 'exams.enter', $section->branch_id);
    }

    /**
     * Makes a draft for every student who has results (students already done are kept).
     *
     * @return Collection<int, ReportCard>
     */
    public function prepare(Section $section, AcademicYear $year, ?Term $term): Collection
    {
        $this->open($year);
        $waiting = Exam::query()->whereIn('id', ExamClass::query()->where('class_id', $section->class_id)->select('exam_id'))
            ->when($term !== null, fn ($q) => $q->where('term_id', $term?->id), fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', '!=', 'published')->orderBy('starts_on')->pluck('name')->unique()->values()->all();

        if ($waiting !== []) {
            throw ValidationException::withMessages(['exams' => __('Publish these exams first: :names.', ['names' => implode(', ', $waiting)])]);
        }

        $results = $this->resultsFor($section, $year, $term);
        $existing = ReportCard::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)
            ->where('period', self::period($term))->pluck('student_id')->all();
        $students = Student::query()->whereIn('ulid', array_column(array_column($results['rows'], 'student'), 'id'))->get()->keyBy('ulid');

        DB::transaction(function () use ($results, $students, $existing, $section, $year, $term): void {
            foreach ($results['rows'] as $row) {
                $student = $students->get($row['student']['id']);

                if ($student === null || in_array($student->id, $existing, true)) {
                    continue;
                }

                ReportCard::query()->create([
                    'academic_year_id' => $year->id, 'term_id' => $term?->id, 'period' => self::period($term),
                    'section_id' => $section->id, 'student_id' => $student->id, 'status' => 'draft',
                    'teacher_comment' => $this->suggestion($student, $row, $results, $section, $year, $term),
                ]);
            }
        });

        $this->activity->record('report_cards.prepared', ['type' => 'section', 'id' => $section->ulid, 'label' => $section->label().' · '.$this->periodName($year, $term)]);

        return $this->cards($section, $year, $term);
    }

    /**
     * @param  array{teacher_comment?: string|null, principal_comment?: string|null}  $comments
     */
    public function comment(ReportCard $card, array $comments): ReportCard
    {
        if ($card->status !== 'draft') {
            throw ValidationException::withMessages(['card' => __('This report card is approved. Ask the principal to open it again.')]);
        }

        $this->open(AcademicYear::query()->findOrFail($card->academic_year_id));
        $card->update(array_map(fn (?string $c): ?string => $c === null || trim($c) === '' ? null : trim($c), $comments));

        return $card;
    }

    /** The principal approves every draft: what each card shows is frozen from now on. */
    public function approve(User $user, Section $section, AcademicYear $year, ?Term $term): int
    {
        $this->open($year);
        $cards = $this->cards($section, $year, $term)->where('status', 'draft');
        $membership = $this->access->membership($user);

        DB::transaction(function () use ($cards, $membership): void {
            foreach ($cards as $card) {
                $card->update(['snapshot' => $this->content($card), 'status' => 'approved', 'approved_by' => $membership?->id, 'approved_at' => now()]);
            }
        });

        $this->record('report_cards.approved', $section, $year, $term, $cards->count());

        return $cards->count();
    }

    /** Back to draft (before publishing), for example to fix a comment. */
    public function reopen(Section $section, AcademicYear $year, ?Term $term): int
    {
        $this->open($year);
        $count = ReportCard::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)->where('period', self::period($term))
            ->where('status', 'approved')->update(['status' => 'draft', 'snapshot' => null, 'approved_by' => null, 'approved_at' => null]);
        $this->record('report_cards.reopened', $section, $year, $term, $count);

        return $count;
    }

    public function publish(User $user, Section $section, AcademicYear $year, ?Term $term): int
    {
        $this->open($year);

        if ($this->cards($section, $year, $term)->where('status', 'draft')->isNotEmpty()) {
            throw ValidationException::withMessages(['cards' => __('Approve every report card first.')]);
        }

        $approved = ReportCard::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)->where('period', self::period($term))
            ->where('status', 'approved');
        $students = array_values((clone $approved)->pluck('student_id')->map(fn ($id): int => (int) $id)->all());
        $count = $approved->update(['status' => 'published', 'published_by' => $this->access->membership($user)?->id, 'published_at' => now()]);
        $this->record('report_cards.published', $section, $year, $term, $count);
        // Parents hear; telling them must never stop publishing.
        $told = rescue(fn (): array => $this->notices->reportCards($students, $year, $term), []);
        ReportCard::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)->where('period', self::period($term))
            ->whereIn('student_id', $told)->update(['parents_told_at' => now()]);

        return $count;
    }

    /**
     * What a card shows: the frozen copy once approved, otherwise worked out now.
     *
     * @return array<string, mixed>
     */
    public function content(ReportCard $card): array
    {
        if ($card->snapshot !== null) {
            return $card->snapshot;
        }

        $school = $this->context->get() ?? throw new LogicException('No school.');
        // The same for every card of a section: looked up once.
        $section = $this->memo('section:'.$card->section_id, fn () => Section::query()->with(['schoolClass', 'classTeacher.user'])->findOrFail($card->section_id));
        $year = $this->memo('year:'.$card->academic_year_id, fn () => AcademicYear::query()->findOrFail($card->academic_year_id));
        $term = $card->term_id === null ? null : $this->memo('term:'.$card->term_id, fn () => Term::query()->findOrFail($card->term_id));
        $student = Student::query()->withTrashed()->findOrFail($card->student_id);
        $results = $this->resultsFor($section, $year, $term);
        $row = self::rowOf($results, $student->ulid);
        $scale = $this->memo('scale:'.$section->id, fn () => $this->grading->scaleFor($section->schoolClass ?? throw new LogicException('A section without its class.')));
        $remark = fn (?string $grade): ?string => $grade === null ? null : $scale->bands->first(fn (GradeBand $b): bool => $b->label === $grade)?->remark;
        $columns = $term !== null ? $this->examColumns($section, $term, $student) : null;
        $showRank = $this->settings->bool('exams.show_rank');

        return [
            'school' => $this->memo('school', fn () => ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $this->brand->logoDataUri($school)]),
            'student' => ['name' => $student->fullName(), 'number' => $student->student_no],
            'section' => $section->label(),
            'class_teacher' => $section->classTeacher?->user?->name,
            'period' => $this->periodName($year, $term),
            'is_year' => $term === null,
            'words' => $results['words'],
            'columns' => $term !== null ? ($columns['names'] ?? []) : array_column($results['terms'], 'name'),
            'subjects' => array_values(array_map(function (array $subject) use ($row, $term, $columns, $results, $remark): array {
                $cell = $row['cells'][$subject['id']] ?? null;
                $parts = $term !== null
                    ? array_map(fn (string $examId): ?float => $columns['marks'][$examId][$subject['id']] ?? null, $columns['ids'] ?? [])
                    : array_map(fn (array $t): mixed => $cell['terms'][$t['id']] ?? null, $results['terms']);

                return ['name' => $subject['name'], 'parts' => $parts, 'percent' => $cell['percent'] ?? null,
                    'grade' => $cell['grade'] ?? null, 'remark' => $remark($cell['grade'] ?? null), 'pass' => $cell['pass'] ?? null];
            }, $results['subjects'])),
            'average' => $row['average'] ?? null,
            'grade' => $row['grade'] ?? null,
            'remark' => $remark($row['grade'] ?? null),
            'rank' => $showRank ? ($row['rank'] ?? null) : null,
            'ranked' => $showRank ? $results['ranked'] : null,
            'failed' => $row['failed'] ?? 0,
            'attendance' => $this->attendance($school, $student, $term !== null ? $term->starts_on->toDateString() : $year->starts_on->toDateString(),
                $term !== null ? $term->ends_on->toDateString() : $year->ends_on->toDateString()),
            'teacher_comment' => $card->teacher_comment,
            'principal_comment' => $card->principal_comment,
            'next_term' => $term === null ? null : $this->memo('next:'.$term->id, fn () => Term::query()->where('academic_year_id', $year->id)
                ->where('starts_on', '>', $term->ends_on->toDateString())->orderBy('starts_on')->value('starts_on')?->toDateString()),
            'issued' => now()->toDateString(),
        ];
    }

    public function periodName(AcademicYear $year, ?Term $term): string
    {
        return $term === null ? (string) __('School year :year', ['year' => $year->name]) : $term->name.' · '.$year->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function resultsFor(Section $section, AcademicYear $year, ?Term $term): array
    {
        // Keyed by school too: one object may serve several schools (a queue worker, the demo).
        $key = $this->context->idOrFail().':'.$section->id.':'.self::period($term);

        return $this->cache[$key] ??= $term === null ? $this->results->year($year, $section) : $this->results->term($term, $section);
    }

    /**
     * Each exam's % per subject for one student (term cards show them beside the term result).
     *
     * @return array{ids: list<string>, names: list<string>, marks: array<string, array<string, float|null>>}
     */
    private function examColumns(Section $section, Term $term, Student $student): array
    {
        $key = $this->context->idOrFail().':'.$section->id.':exams:'.$term->id;
        $exams = $this->memo('exams:'.$section->class_id.':'.$term->id, fn () => Exam::query()->with('term')->where('term_id', $term->id)
            ->whereIn('id', ExamClass::query()->where('class_id', $section->class_id)->select('exam_id'))
            ->orderByRaw('starts_on is null')->orderBy('starts_on')->orderBy('id')->get());
        $all = $this->cache[$key] ??= $exams->mapWithKeys(fn (Exam $e): array => [$e->ulid => $this->results->exam($e, $section)])->all();
        $marks = [];

        foreach ($all as $examId => $result) {
            $row = self::rowOf($result, $student->ulid);
            $marks[$examId] = array_map(fn (array $cell): ?float => $cell['percent'] === null ? null : (float) $cell['percent'], $row['cells'] ?? []);
        }

        return ['ids' => array_map(strval(...), array_keys($all)),
            'names' => array_values($exams->map(fn (Exam $e): string => sprintf('%s (%s%%)', $e->name, $e->weight_bp / 100))->all()), 'marks' => $marks];
    }

    /**
     * @return array{present: int, absent: int, late: int, excused: int, rate: float|null}|null
     */
    private function attendance(School $school, Student $student, string $from, string $to): ?array
    {
        // Attendance is its own module: shown only when the school has it.
        if (! class_exists(AttendanceReports::class) || ! $this->features->enabled('attendance', $school)) {
            return null;
        }

        $totals = AttendanceReports::totals(app(AttendanceReports::class)->studentDays($student, $from, min($to, now()->toDateString())));

        return $totals['days'] === 0 ? null : ['present' => $totals['present'], 'absent' => $totals['absent'], 'late' => $totals['late'],
            'excused' => $totals['excused'], 'rate' => $totals['rate']];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $results
     */
    private function suggestion(Student $student, array $row, array $results, Section $section, AcademicYear $year, ?Term $term): string
    {
        $scored = array_filter($row['cells'], fn (array $c): bool => $c['percent'] !== null);
        $names = array_column($results['subjects'], 'name', 'id');
        uasort($scored, fn (array $a, array $b): int => $b['percent'] <=> $a['percent']);
        $previous = null;

        if ($term !== null) {
            $before = $this->memo('before:'.$term->id, fn () => Term::query()->where('academic_year_id', $year->id)
                ->where('ends_on', '<', $term->starts_on->toDateString())->orderByDesc('starts_on')->first());
            $previous = $before === null ? null : self::rowOf($this->resultsFor($section, $year, $before), $student->ulid)['average'] ?? null;
        }

        $school = $this->context->get() ?? throw new LogicException('No school.');
        $attendance = $this->attendance($school, $student, $term !== null ? $term->starts_on->toDateString() : $year->starts_on->toDateString(),
            $term !== null ? $term->ends_on->toDateString() : $year->ends_on->toDateString());
        $bands = $this->memo('scale:'.$section->id, fn () => $this->grading->scaleFor($section->schoolClass ?? throw new LogicException('A section without its class.')))->bands->values();

        return $this->writer->suggest([
            'first_name' => $student->first_name,
            'average' => $row['average'],
            'previous' => $previous === null ? null : (float) $previous,
            // Strongest and weakest only mean something with two subjects or more.
            'best' => count($scored) < 2 ? null : $names[array_key_first($scored)] ?? null,
            'weakest' => count($scored) < 2 ? null : $names[array_key_last($scored)] ?? null,
            'failed' => (int) $row['failed'],
            'attendance' => $attendance['rate'] ?? null,
            'words' => (bool) $results['words'],
            // Words scales: grades in the better half of the list.
            'top_words' => count(array_filter($row['cells'], fn (array $c): bool => $c['word'] !== null
                && $bands->search(fn (GradeBand $b): bool => $b->label === $c['word']) < intdiv($bands->count(), 2))),
            'subjects' => count(array_filter($row['cells'], fn (array $c): bool => $c['word'] !== null || $c['percent'] !== null)),
        ]);
    }

    /**
     * One student's row in worked-out results.
     *
     * @param  array<string, mixed>  $results
     * @return array<string, mixed>|null
     */
    public static function rowOf(array $results, string $studentUlid): ?array
    {
        foreach ((array) ($results['rows'] ?? []) as $row) {
            if (is_array($row) && is_array($row['student'] ?? null) && ($row['student']['id'] ?? null) === $studentUlid) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $make
     * @return T
     */
    private function memo(string $key, callable $make): mixed
    {
        $key = $this->context->idOrFail().':'.$key;

        if (! array_key_exists($key, $this->memos)) {
            $this->memos[$key] = $make();
        }

        /** @var T */
        return $this->memos[$key];
    }

    private function open(AcademicYear $year): void
    {
        if ($year->archived_at !== null) {
            throw ValidationException::withMessages(['year' => __('This school year is archived. You can look, not change.')]);
        }
    }

    private function record(string $action, Section $section, AcademicYear $year, ?Term $term, int $count): void
    {
        $this->activity->record($action, ['type' => 'section', 'id' => $section->ulid, 'label' => $section->label().' · '.$this->periodName($year, $term)],
            ['cards' => ['new' => $count]]);
    }

    /** Who decides (approve, open again, publish, principal's comment). */
    public function mayDecide(User $user, Section $section): bool
    {
        return $this->access->can($user, 'exams.publish', $section->branch_id);
    }
}
