<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Fees\FeeLock;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\ReportCardPdf;
use Modules\Exams\ReportCards;
use Modules\Exams\Results;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Results of one child for the parent portal: every published exam of this year (with a chart of
 * the averages) and the published report cards. Held while the fee lock holds results (D97); the
 * position only when the school allows it (D137).
 */
final class ParentResultsController extends Controller
{
    public function __construct(
        private readonly Families $families,
        private readonly Results $results,
        private readonly ReportCards $cards,
        private readonly ReportCardPdf $pdf,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
        private readonly FeeLock $lock,
    ) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        $this->families->isParentOf($this->currentUser($request)->id, $student->id) || abort(404);
        $school = School::query()->findOrFail($this->context->idOrFail());

        if ($this->lock->isLocked($school, $student->id)) {
            return response()->json(['held' => true, 'exams' => [], 'report_cards' => []]);
        }

        $year = Enrollments::currentYear();
        $place = $year === null ? null : Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->first();
        $exams = [];

        if ($year !== null && $place !== null) {
            $section = Section::query()->with('schoolClass')->findOrFail($place->section_id);
            $rank = $this->settings->bool('exams.show_rank') && $this->settings->bool('exams.parents_see_rank');
            $published = Exam::query()->with('term')->where('academic_year_id', $year->id)->where('status', 'published')
                ->whereIn('id', ExamSubject::query()->whereIn('id', Mark::query()->where('student_id', $student->id)->select('exam_subject_id'))->select('exam_id'))
                ->orderBy('starts_on')->orderBy('id')->get();

            foreach ($published as $exam) {
                $exams[] = $this->exam($exam, $section, $student, $rank);
            }
        }

        return response()->json([
            'held' => false,
            'exams' => $exams,
            'report_cards' => ReportCard::query()->where('student_id', $student->id)->where('status', 'published')->orderByDesc('published_at')->get()
                ->map(fn (ReportCard $c): array => ['id' => $c->ulid, 'period' => $this->period($c), 'published_at' => $c->published_at?->toIso8601String()])
                ->values()->all(),
        ]);
    }

    public function reportCard(Request $request, Student $student, ReportCard $card): Response
    {
        $this->families->isParentOf($this->currentUser($request)->id, $student->id) || abort(404);
        ($card->student_id === $student->id && $card->status === 'published') || abort(404);
        $this->lock->isLocked(School::query()->findOrFail($this->context->idOrFail()), $student->id) && abort(403, __('Results are held until the fees are paid.'));

        return $this->pdf->response(collect([$card]), trim($student->first_name.' '.$student->last_name).' '.$this->period($card));
    }

    /**
     * @return array<string, mixed>
     */
    private function exam(Exam $exam, Section $section, Student $student, bool $rank): array
    {
        $data = $this->results->exam($exam, $section);
        $row = [];

        foreach ((array) ($data['rows'] ?? []) as $candidate) {
            if (is_array($candidate) && is_array($candidate['student'] ?? null) && ($candidate['student']['id'] ?? null) === $student->ulid) {
                $row = $candidate;
            }
        }

        $cells = is_array($row['cells'] ?? null) ? $row['cells'] : [];
        $subjects = [];

        foreach ((array) ($data['subjects'] ?? []) as $subject) {
            $cell = is_array($subject) ? ($cells[$subject['id'] ?? ''] ?? null) : null;

            if (is_array($subject) && is_array($cell)) {
                $subjects[] = ['name' => (string) ($subject['name'] ?? ''), 'percent' => is_numeric($cell['percent'] ?? null) ? (float) $cell['percent'] : null,
                    'grade' => is_string($cell['grade'] ?? null) ? $cell['grade'] : (is_string($cell['word'] ?? null) ? $cell['word'] : null),
                    'pass' => is_bool($cell['pass'] ?? null) ? $cell['pass'] : null];
            }
        }

        return [
            'id' => $exam->ulid,
            'name' => $exam->name,
            'term' => $exam->term?->name,
            'average' => is_numeric($row['average'] ?? null) ? (float) $row['average'] : null,
            'grade' => is_string($row['grade'] ?? null) ? $row['grade'] : null,
            'pass' => is_bool($row['pass'] ?? null) ? $row['pass'] : null,
            'rank' => $rank && is_int($row['rank'] ?? null) ? $row['rank'] : null,
            'subjects' => $subjects,
        ];
    }

    private function period(ReportCard $card): string
    {
        $year = AcademicYear::query()->findOrFail($card->academic_year_id);

        return $this->cards->periodName($year, $card->term_id === null ? null : Term::query()->find($card->term_id));
    }
}
