<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Calendar\SchoolCalendar;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Grading;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\ExamType;
use Modules\Exams\Models\GradingScale;
use Modules\Exams\ReportCards;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\StudentSubject;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Exams for a demo school (Phase 4): in every term of last year and this year,
 * CAT 1 (15%), CAT 2 (15%) and End of term (70%) for school classes, and one
 * "Term review" (100%, words only) for KG classes. Exams are open for marks from their
 * first day until 21 days after the last; then published. Later ones are drafts.
 */
final class DemoExams
{
    /** Days after an exam in which teachers enter marks; then results are published. */
    private const MARKING_DAYS = 21;

    public function __construct(
        private readonly ExamPlanner $planner,
        private readonly Grading $grading,
        private readonly SchoolCalendar $calendar,
        private readonly ReportCards $cards,
    ) {}

    private const CHUNK = 1000;

    private Randomizer $random;

    /** @var array<int, float> student id => usual % (steady from exam to exam) */
    private array $ability = [];

    /**
     * @return array{exams: int, marks: int, report_cards: int}
     */
    public function fill(User $owner, AcademicYear $previous, AcademicYear $current, int $seed): array
    {
        $this->random = new Randomizer(new Mt19937($seed + 11));
        $this->ability = [];
        $this->grading->scales();
        $type = fn (string $name, string $code, int $sort): int => ExamType::query()->create(['name' => $name, 'code' => $code, 'sort' => $sort])->id;
        $types = ['CAT' => $type('CAT', 'CAT', 10), 'EOT' => $type('End of term', 'EOT', 20), 'REV' => $type('Term review', 'REV', 30)];

        $classes = SchoolClass::query()->orderBy('sort')->get();
        $kg = $classes->where('level', 'kg')->values();
        $school = $classes->where('level', '!=', 'kg')->values();
        $today = $this->calendar->today();
        $count = 0;
        $marks = 0;

        foreach ([$previous, $current] as $year) {
            foreach (Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->get() as $term) {
                // Exams only on school days (never in a break or on a holiday).
                $open = $this->calendar->openDaysBetween($term->starts_on->toDateString(), $term->ends_on->toDateString());

                if ($open === []) {
                    continue;
                }

                $last = count($open) - 1;
                $slice = fn (int $first, int $days): array => [$open[min($first, $last)], $open[min($first + $days - 1, $last)]];
                // A short term (a quarter) keeps the same order: CAT 1, CAT 2, then the end of term.
                $plans = [
                    [$school, $types['CAT'], 'CAT 1', 1500, $slice(min(15, intdiv($last, 4)), 5)],
                    [$school, $types['CAT'], 'CAT 2', 1500, $slice(min(40, intdiv($last * 2, 3)), 5)],
                    [$school, $types['EOT'], 'End of term', 7000, $slice(max(0, $last - 6), 7)],
                    [$kg, $types['REV'], 'Term review', 10000, $slice(max(0, $last - 6), 7)],
                ];

                foreach ($plans as [$forClasses, $type, $name, $weight, [$fromDay, $toDay]]) {
                    if ($forClasses->isEmpty()) {
                        continue;
                    }

                    $from = CarbonImmutable::parse($fromDay);
                    $to = CarbonImmutable::parse($toDay);
                    $exam = $this->planner->create($term, $type, [
                        'name' => $name, 'weight_bp' => $weight, 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(),
                    ], $forClasses);
                    // Teachers get three weeks after an exam to enter its marks.
                    $status = match (true) {
                        $from->toDateString() > $today => 'draft',
                        $to->addDays(self::MARKING_DAYS)->toDateString() < $today => 'closed',
                        default => 'open',
                    };
                    // Results are published when the marking time is over: all of last year, and this year's exams whose
                    // marking time is over (so parents see this year's results and the chart in the portal).
                    $published = $year->id === $previous->id || $status === 'closed';
                    $exam->update($published
                        ? ['status' => 'published', 'published_at' => $to->addDays(self::MARKING_DAYS)->setTime(15, 0)]
                        : ['status' => $status]);
                    $this->timetable($exam, $from, $to);
                    $count++;

                    if ($status !== 'draft') {
                        // An open exam is half entered: teachers are still at it.
                        $marks += $this->marks($exam, $year, $from->toDateString(), $to->toDateString(), $status === 'open');
                    }
                }
            }
        }

        return ['exams' => $count, 'marks' => $marks, 'report_cards' => $this->reportCards($owner, $previous)];
    }

    /**
     * Last year's report cards (each term and the whole year), with a principal's comment
     * on some, approved and published — as a school would have them.
     */
    private function reportCards(User $owner, AcademicYear $year): int
    {
        $count = 0;
        $terms = Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->get();
        $notes = ['Well done this year.', 'Keep working steadily.', 'We are proud of your effort.'];

        foreach (Section::query()->with('schoolClass')->orderBy('id')->get() as $section) {
            foreach ([...$terms->all(), null] as $term) {
                $cards = $this->cards->prepare($section, $year, $term);

                foreach ($cards as $n => $card) {
                    if ($n % 4 === 0) {
                        $card->update(['principal_comment' => $notes[$n % count($notes)]]);
                    }
                }

                $this->cards->approve($owner, $section, $year, $term);
                $count += $this->cards->publish($owner, $section, $year, $term);
            }
        }

        return $count;
    }

    /**
     * Marks of one exam for every section of its classes, written in bulk. Each student has
     * a usual level; a mark is that level plus some luck. About 2% are absent, 1% excused.
     */
    private function marks(Exam $exam, AcademicYear $year, string $from, string $to, bool $half): int
    {
        $school = app(CurrentSchool::class)->idOrFail();
        $subjects = ExamSubject::query()->where('exam_id', $exam->id)->get();
        $sections = Section::query()->whereIn('class_id', $subjects->pluck('class_id')->unique())->get();
        $scales = $this->grading->scalesFor(SchoolClass::query()->whereIn('id', $subjects->pluck('class_id')->unique())->get());
        $electives = ClassSubject::query()->whereIn('class_id', $subjects->pluck('class_id')->unique())->where('is_elective', true)
            ->get()->mapWithKeys(fn (ClassSubject $c): array => [$c->class_id.':'.$c->subject_id => true]);
        $takers = StudentSubject::query()->where('academic_year_id', $year->id)->get()
            ->groupBy('subject_id')->map(fn ($rows): array => array_flip($rows->pluck('student_id')->map(fn ($id): int => (int) $id)->all()));
        $roll = Enrollment::query()->where('academic_year_id', $year->id)->whereIn('section_id', $sections->pluck('id'))
            ->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->get(['section_id', 'student_id'])->groupBy('section_id');
        $now = now()->format('Y-m-d H:i:s');
        $rows = [];
        $count = 0;

        foreach ($sections as $section) {
            foreach ($subjects->where('class_id', $section->class_id) as $n => $subject) {
                if ($half && $n % 2 === 1) {
                    continue;
                }

                $scale = $scales[$section->class_id];
                $students = $roll->get($section->id, collect())->pluck('student_id')->map(fn ($id): int => (int) $id)->unique()
                    ->filter(fn (int $id): bool => ! isset($electives[$section->class_id.':'.$subject->subject_id]) || isset($takers->get($subject->subject_id, [])[$id]));

                if ($students->isEmpty()) {
                    continue;
                }

                $sheet = DB::table('mark_sheets')->insertGetId(['school_id' => $school, 'ulid' => strtolower((string) Str::ulid()),
                    'exam_subject_id' => $subject->id, 'section_id' => $section->id, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);

                foreach ($students as $student) {
                    $roll100 = $this->random->getInt(1, 100);
                    $percent = max(0.0, min(100.0, ($this->ability[$student] ??= (float) $this->random->getInt(35, 95)) + $this->random->getInt(-12, 12)));
                    $mark = match (true) {
                        $roll100 <= 2 => ['state' => 'absent', 'score' => null, 'word' => null],
                        $roll100 === 3 => ['state' => 'excused', 'score' => null, 'word' => null],
                        $scale->usesWords() => ['state' => 'scored', 'score' => null, 'word' => $this->word($scale, $percent)],
                        // Whole marks, or halves now and then, as teachers give them.
                        default => ['state' => 'scored', 'score' => number_format(round($percent * $subject->max_marks / 100 * 2) / 2, 2, '.', ''), 'word' => null],
                    };
                    $rows[] = ['school_id' => $school, 'mark_sheet_id' => $sheet, 'exam_subject_id' => $subject->id, 'student_id' => $student,
                        'created_at' => $now, 'updated_at' => $now] + $mark;
                    $count++;

                    if (count($rows) >= self::CHUNK) {
                        DB::table('marks')->insert($rows);
                        $rows = [];
                    }
                }
            }
        }

        if ($rows !== []) {
            DB::table('marks')->insert($rows);
        }

        return $count;
    }

    /**
     * The exam timetable: two subjects a day (08:00–09:30 and 10:30–12:00), school days only.
     */
    private function timetable(Exam $exam, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $days = $this->calendar->openDaysBetween($from->toDateString(), $to->toDateString());

        if ($days === []) {
            return;
        }

        foreach (ExamSubject::query()->where('exam_id', $exam->id)->with('subject')->get()->groupBy('class_id') as $subjects) {
            foreach ($subjects->sortBy(fn (ExamSubject $s): string => (string) $s->subject?->name)->values() as $n => $subject) {
                $day = $days[intdiv($n, 2) % count($days)];
                [$start, $end] = $n % 2 === 0 ? ['08:00', '09:30'] : ['10:30', '12:00'];
                // More subjects than slots: later ones share the last day without a time.
                $subject->update(intdiv($n, 2) < count($days)
                    ? ['sits_on' => $day, 'starts_at' => $start, 'ends_at' => $end]
                    : ['sits_on' => $days[count($days) - 1], 'starts_at' => null, 'ends_at' => null]);
            }
        }
    }

    /** Words scales: the better the level, the higher in the list (the first grade is the best). */
    private function word(GradingScale $scale, float $percent): string
    {
        $labels = $scale->bands->pluck('label')->values()->all();
        $index = (int) min(count($labels) - 1, max(0, floor((100 - $percent) / (100 / count($labels)))));

        return (string) $labels[$index];
    }
}
