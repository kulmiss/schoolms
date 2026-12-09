<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Activity\ActivityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\ExamTermWeight;

/**
 * Plans exams: which classes sit them, with which subjects and maximum marks, and how much
 * each exam counts in the term result (D79) and each term in the year result (D80).
 * Weights are kept in hundredths of a percent, so 100% is exactly 10000.
 */
final class ExamPlanner
{
    public const FULL = 10000;

    public const DEFAULT_MAX_MARKS = 100;

    public function __construct(private readonly ActivityLog $activity) {}

    /**
     * @param  array{name: string, weight_bp: int, starts_on?: string|null, ends_on?: string|null}  $data
     * @param  Collection<int, SchoolClass>  $classes
     */
    public function create(Term $term, int $typeId, array $data, Collection $classes): Exam
    {
        $year = $this->openYear($term);
        $this->checkDates($term, $data['starts_on'] ?? null, $data['ends_on'] ?? null);

        return DB::transaction(function () use ($term, $year, $typeId, $data, $classes): Exam {
            $exam = Exam::query()->create([
                'academic_year_id' => $year->id, 'term_id' => $term->id, 'exam_type_id' => $typeId,
                'name' => $data['name'], 'weight_bp' => $data['weight_bp'],
                'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null, 'status' => 'draft',
            ]);
            $this->addClasses($exam, $classes);

            return $exam;
        });
    }

    /**
     * @param  array{name?: string, weight_bp?: int, starts_on?: string|null, ends_on?: string|null, exam_type_id?: int}  $data
     * @param  Collection<int, SchoolClass>|null  $classes  the new list of classes, or null to keep them
     */
    public function update(Exam $exam, array $data, ?Collection $classes): Exam
    {
        $term = $exam->term ?? throw new LogicException('An exam without its term.');
        $this->openYear($term);
        $this->checkDates($term, array_key_exists('starts_on', $data) ? $data['starts_on'] : $exam->starts_on?->toDateString(),
            array_key_exists('ends_on', $data) ? $data['ends_on'] : $exam->ends_on?->toDateString());

        return DB::transaction(function () use ($exam, $data, $classes): Exam {
            $exam->update($data);

            if ($classes !== null) {
                $current = $exam->classes()->pluck('class_id')->all();
                $wanted = $classes->pluck('id')->all();
                $this->addClasses($exam, $classes->reject(fn (SchoolClass $c): bool => in_array($c->id, $current, true)));
                $gone = array_values(array_diff($current, $wanted));

                if ($gone !== []) {
                    $this->activity->quietly(function () use ($exam, $gone): void {
                        ExamSubject::query()->where('exam_id', $exam->id)->whereIn('class_id', $gone)->delete();
                        ExamClass::query()->where('exam_id', $exam->id)->whereIn('class_id', $gone)->delete();
                    });
                }
            }

            return $exam->refresh();
        });
    }

    /**
     * Each class with the total weight of the term's exams it sits (100% is complete).
     *
     * @return list<array{class: SchoolClass, weight_bp: int, exams: int}>
     */
    public function weights(Term $term): array
    {
        $rows = ExamClass::query()->join('exams', 'exams.id', '=', 'exam_classes.exam_id')
            ->where('exams.term_id', $term->id)->whereNull('exams.deleted_at')
            ->selectRaw('exam_classes.class_id, sum(exams.weight_bp) as total, count(*) as exams')
            ->groupBy('exam_classes.class_id')->toBase()->get()->keyBy('class_id');

        return array_values(SchoolClass::query()->orderBy('sort')->orderBy('name')->orderBy('id')->get()
            ->map(fn (SchoolClass $c): array => [
                'class' => $c,
                'weight_bp' => (int) ($rows->get($c->id)->total ?? 0),
                'exams' => (int) ($rows->get($c->id)->exams ?? 0),
            ])->all());
    }

    /**
     * How much each term counts in the year result. Terms count equally unless the school
     * set weights; equal shares give the last term what is left over, so they add to 100%.
     *
     * @return array<int, int> term id => weight in hundredths of a percent
     */
    public function termWeights(AcademicYear $year): array
    {
        $terms = Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->orderBy('id')->pluck('id')->all();

        if ($terms === []) {
            return [];
        }

        $set = ExamTermWeight::query()->whereIn('term_id', $terms)->pluck('weight_bp', 'term_id');

        if ($set->count() === count($terms)) {
            return array_combine($terms, array_map(fn (int $id): int => (int) $set->get($id), $terms));
        }

        $share = intdiv(self::FULL, count($terms));
        $weights = array_fill_keys($terms, $share);
        $weights[$terms[array_key_last($terms)]] += self::FULL - $share * count($terms);

        return $weights;
    }

    /**
     * @param  array<int, int>|null  $weights  term id => weight (hundredths of a percent); null = equal
     */
    public function setTermWeights(AcademicYear $year, ?array $weights): void
    {
        if ($year->archived_at !== null) {
            throw ValidationException::withMessages(['year' => __('This school year is archived. You can look, not change.')]);
        }

        $terms = Term::query()->where('academic_year_id', $year->id)->pluck('id')->all();

        if ($weights !== null) {
            sort($terms);
            $given = array_keys($weights);
            sort($given);

            if ($given !== $terms) {
                throw ValidationException::withMessages(['weights' => __('Give a weight for every term of the year.')]);
            }

            if (array_sum($weights) !== self::FULL) {
                throw ValidationException::withMessages(['weights' => __('The terms must add up to 100%.')]);
            }
        }

        DB::transaction(function () use ($terms, $weights): void {
            ExamTermWeight::query()->whereIn('term_id', $terms)->delete();

            foreach ($weights ?? [] as $termId => $weight) {
                ExamTermWeight::query()->create(['term_id' => $termId, 'weight_bp' => $weight]);
            }
        });
    }

    /**
     * Adds classes with all their subjects (maximum marks 100; the school can change it).
     *
     * @param  Collection<int, SchoolClass>  $classes
     */
    private function addClasses(Exam $exam, Collection $classes): void
    {
        if ($classes->isEmpty()) {
            return;
        }

        $this->activity->quietly(function () use ($exam, $classes): void {
            // Subjects in the recycle bin are left out.
            $subjects = ClassSubject::query()->whereIn('class_id', $classes->pluck('id'))->whereIn('subject_id', Subject::query()->select('id'))
                ->orderBy('id')->get(['class_id', 'subject_id']);

            foreach ($classes as $class) {
                ExamClass::query()->create(['exam_id' => $exam->id, 'class_id' => $class->id]);
            }

            foreach ($subjects as $subject) {
                ExamSubject::query()->create([
                    'exam_id' => $exam->id, 'class_id' => $subject->class_id, 'subject_id' => $subject->subject_id, 'max_marks' => self::DEFAULT_MAX_MARKS,
                ]);
            }
        });
    }

    private function openYear(Term $term): AcademicYear
    {
        $year = AcademicYear::query()->findOrFail($term->academic_year_id);

        if ($year->archived_at !== null) {
            throw ValidationException::withMessages(['term' => __('This school year is archived. You can look, not change.')]);
        }

        return $year;
    }

    private function checkDates(Term $term, ?string $from, ?string $to): void
    {
        if (($from === null) !== ($to === null)) {
            throw ValidationException::withMessages(['ends_on' => __('Give both the first and the last day, or neither.')]);
        }

        if ($from === null || $to === null) {
            return;
        }

        if ($to < $from) {
            throw ValidationException::withMessages(['ends_on' => __('The last day cannot be before the first day.')]);
        }

        if ($from < $term->starts_on->toDateString() || $to > $term->ends_on->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('The exam days must be inside the term.')]);
        }
    }
}
