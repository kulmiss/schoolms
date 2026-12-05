<?php

declare(strict_types=1);

namespace Modules\Exams;

use Illuminate\Support\Collection;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Results of a section, worked out from the marks (never stored, so they are never stale).
 *
 * - A mark is a % of its maximum. Absent = 0%; excused or not entered = left out (Q27).
 * - Term result of a subject (D79): the exams' %, each counted by its weight, divided by the
 *   weights of the exams that count for this student (so an excused exam is not a zero).
 * - Average: the plain average of the student's subject results.
 * - Position: by average, rounded to 2 decimals; equal averages share a place (1, 2, 2, 4).
 * - Words-only classes (D82): the grade picked in the latest exam; no %, average or position.
 */
final class Results
{
    public function __construct(private readonly Grading $grading, private readonly ExamPlanner $planner) {}

    /**
     * The year (D80): each subject's term results, counted by the term weights (equal unless
     * the school set them), divided by the weights of the terms that have a result. Average,
     * grade and position as for a term. Words-only classes: the latest term's grade.
     *
     * @return array<string, mixed>
     */
    public function year(AcademicYear $year, Section $section): array
    {
        $terms = Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->orderBy('id')->get();
        $weights = $this->planner->termWeights($year);
        $parts = $terms->map(fn (Term $t): array => ['term' => $t, 'result' => $this->term($t, $section)]);
        $scale = $this->grading->scaleFor($section->schoolClass ?? throw new LogicException('A section without its class.'));
        $words = $scale->usesWords();
        $subjects = collect($parts->pluck('result.subjects')->all())->flatten(1)->unique('id')->sortBy('name')->values();
        $students = [];

        foreach ($parts as ['term' => $term, 'result' => $result]) {
            foreach ($result['rows'] as $row) {
                $students[$row['student']['id']] ??= ['student' => $row['student'], 'terms' => []];
                $students[$row['student']['id']]['terms'][$term->id] = $row['cells'];
            }
        }

        $rows = [];

        foreach ($students as ['student' => $student, 'terms' => $byTerm]) {
            $cells = [];
            $results = [];
            $failed = 0;

            foreach ($subjects as $subject) {
                $sum = 0.0;
                $weight = 0;
                $word = null;
                $perTerm = [];

                foreach ($terms as $term) {
                    $cell = $byTerm[$term->id][$subject['id']] ?? null;
                    $perTerm[$term->ulid] = $cell === null ? null : ($words ? $cell['word'] : $cell['percent']);

                    if ($cell === null) {
                        continue;
                    }

                    if ($words) {
                        $word = $cell['word'] ?? $word;
                    } elseif ($cell['percent'] !== null) {
                        $sum += (float) $cell['percent'] * ($weights[$term->id] ?? 0);
                        $weight += $weights[$term->id] ?? 0;
                    }
                }

                $percent = ! $words && $weight > 0 ? round($sum / $weight, 2) : null;
                $band = $percent !== null ? Grading::bandFor($scale, $percent) : ($word !== null ? $scale->bands->firstWhere('label', $word) : null);
                $failed += $band !== null && ! $band->is_pass ? 1 : 0;

                if ($percent !== null) {
                    $results[] = $sum / $weight;
                }

                $cells[$subject['id']] = ['percent' => $percent, 'grade' => $band?->label, 'pass' => $band?->is_pass, 'word' => $words ? $word : null, 'terms' => $perTerm];
            }

            $average = $words || $results === [] ? null : round(array_sum($results) / count($results), 2);
            $band = $average === null ? null : Grading::bandFor($scale, $average);
            $rows[] = ['student' => $student, 'cells' => $cells, 'average' => $average, 'grade' => $band?->label,
                'pass' => $band?->is_pass, 'failed' => $failed, 'rank' => null];
        }

        // The same order as everywhere: last name, first name.
        $order = Student::query()->whereIn('ulid', array_keys($students))->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->pluck('ulid')->flip();
        $rows = self::rank($rows);
        usort($rows, fn (array $a, array $b): int => ($order[$a['student']['id']] ?? PHP_INT_MAX) <=> ($order[$b['student']['id']] ?? PHP_INT_MAX));

        return [
            'words' => $words,
            'scale' => ['id' => $scale->ulid, 'name' => $scale->name, 'kind' => $scale->kind],
            'terms' => $terms->map(fn (Term $t): array => ['id' => $t->ulid, 'name' => $t->name, 'weight' => ($weights[$t->id] ?? 0) / 100])->values()->all(),
            'exams' => [],
            'subjects' => $subjects->all(),
            'rows' => $rows,
            'ranked' => count(array_filter($rows, fn (array $r): bool => $r['rank'] !== null)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function term(Term $term, Section $section): array
    {
        $exams = Exam::query()->where('term_id', $term->id)
            ->whereIn('id', ExamClass::query()->where('class_id', $section->class_id)->select('exam_id'))
            ->orderByRaw('starts_on is null')->orderBy('starts_on')->orderBy('id')->get();

        return $this->work($exams, $section, $term->starts_on->toDateString(), $term->ends_on->toDateString(), $term->academic_year_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function exam(Exam $exam, Section $section): array
    {
        $term = $exam->term ?? throw new LogicException('An exam without its term.');

        return $this->work(collect([$exam]), $section, $exam->starts_on?->toDateString() ?? $term->starts_on->toDateString(),
            $exam->ends_on?->toDateString() ?? $term->ends_on->toDateString(), $exam->academic_year_id);
    }

    /**
     * @param  Collection<int, Exam>  $exams
     * @return array<string, mixed>
     */
    private function work(Collection $exams, Section $section, string $from, string $to, int $yearId): array
    {
        $class = $section->schoolClass ?? throw new LogicException('A section without its class.');
        $scale = $this->grading->scaleFor($class);
        $words = $scale->usesWords();
        $examSubjects = ExamSubject::query()->with('subject')->whereIn('exam_id', $exams->pluck('id'))->where('class_id', $class->id)->get();
        $subjects = $examSubjects->pluck('subject')->filter()->unique('id')->sortBy('name')->values();
        $studentIds = Enrollment::query()->where('section_id', $section->id)->where('academic_year_id', $yearId)
            ->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->pluck('student_id')->unique()->values();
        $students = Student::query()->whereIn('id', $studentIds)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        $marks = Mark::query()->whereIn('exam_subject_id', $examSubjects->pluck('id'))->whereIn('student_id', $students->pluck('id'))
            ->get()->groupBy(fn (Mark $m): string => $m->student_id.':'.$m->exam_subject_id);
        $order = $exams->pluck('id')->flip();
        $weights = $exams->mapWithKeys(fn (Exam $e): array => [$e->id => $e->weight_bp]);
        $bySubject = $examSubjects->groupBy('subject_id')
            ->map(fn (Collection $list): Collection => $list->sortBy(fn (ExamSubject $s): int => (int) $order->get($s->exam_id))->values());
        $rows = [];

        foreach ($students as $student) {
            $cells = [];
            $results = [];
            $failed = 0;

            foreach ($subjects as $subject) {
                $cell = ['percent' => null, 'grade' => null, 'pass' => null, 'word' => null];
                $sum = 0.0;
                $weight = 0;

                foreach ($bySubject->get($subject->id, collect()) as $examSubject) {
                    /** @var Mark|null $mark */
                    $mark = $marks->get($student->id.':'.$examSubject->id)?->first();

                    if ($mark === null || $mark->state === 'excused') {
                        continue;
                    }

                    if ($words) {
                        // The latest exam with a grade wins; "absent" leaves no grade.
                        if ($mark->state === 'scored') {
                            $cell['word'] = $mark->word;
                            $cell['grade'] = $mark->word;
                        }

                        continue;
                    }

                    $percent = $mark->state === 'absent' ? 0.0 : (float) $mark->score * 100 / $examSubject->max_marks;
                    $w = (int) ($weights->get($examSubject->exam_id) ?? 0);
                    $sum += $percent * $w;
                    $weight += $w;
                }

                if ($words && $cell['word'] !== null) {
                    $band = $scale->bands->firstWhere('label', $cell['word']);
                    $cell['pass'] = $band?->is_pass;
                    $failed += $band !== null && ! $band->is_pass ? 1 : 0;
                }

                if (! $words && $weight > 0) {
                    $percent = round($sum / $weight, 2);
                    $band = Grading::bandFor($scale, $percent);
                    $cell = ['percent' => $percent, 'grade' => $band?->label, 'pass' => $band?->is_pass, 'word' => null];
                    $results[] = $sum / $weight;
                    $failed += $band !== null && ! $band->is_pass ? 1 : 0;
                }

                $cells[$subject->ulid] = $cell;
            }

            $average = $words || $results === [] ? null : round(array_sum($results) / count($results), 2);
            $band = $average === null ? null : Grading::bandFor($scale, $average);
            $rows[] = [
                'student' => ['id' => $student->ulid, 'name' => $student->fullName(), 'number' => $student->student_no],
                'cells' => $cells,
                'average' => $average,
                'grade' => $band?->label,
                'pass' => $band?->is_pass,
                'failed' => $failed,
                'rank' => null,
            ];
        }

        $rows = self::rank($rows);

        return [
            'words' => $words,
            'scale' => ['id' => $scale->ulid, 'name' => $scale->name, 'kind' => $scale->kind],
            'exams' => $exams->map(fn (Exam $e): array => ['id' => $e->ulid, 'name' => $e->name, 'weight' => $e->weight_bp / 100])->values()->all(),
            'subjects' => $subjects->map(fn ($s): array => ['id' => $s->ulid, 'name' => $s->name, 'code' => $s->code])->values()->all(),
            'rows' => $rows,
            'ranked' => count(array_filter($rows, fn (array $r): bool => $r['rank'] !== null)),
        ];
    }

    /**
     * Places by average: equal averages share a place, the next place skips (1, 2, 2, 4).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function rank(array $rows): array
    {
        $averages = array_values(array_filter(array_map(fn (array $r): mixed => $r['average'], $rows), fn (mixed $a): bool => $a !== null));
        rsort($averages);

        foreach ($rows as $i => $row) {
            $rows[$i]['rank'] = $row['average'] === null ? null : (int) array_search($row['average'], $averages, true) + 1;
        }

        return $rows;
    }
}
