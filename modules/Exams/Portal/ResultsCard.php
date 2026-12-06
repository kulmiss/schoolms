<?php

declare(strict_types=1);

namespace Modules\Exams\Portal;

use App\Fees\FeeLock;
use App\Models\School;
use App\Models\User;
use App\Portal\PortalCard;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Results;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Parent portal: the latest published results of one child (average and grade; the position only
 * when the school allows it, D137). Held while the fee lock holds results (D97).
 */
final class ResultsCard implements PortalCard
{
    public function __construct(
        private readonly Results $results,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
        private readonly FeeLock $lock,
    ) {}

    public function order(): int
    {
        return 30;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);
        $year = Enrollments::currentYear();
        $place = $student === null || $year === null ? null
            : Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->first();

        if ($student === null || $place === null) {
            return null;
        }

        $exam = Exam::query()->where('academic_year_id', $year->id)->where('status', 'published')
            ->whereIn('id', ExamSubject::query()->whereIn('id', Mark::query()->where('student_id', $student->id)->select('exam_subject_id'))->select('exam_id'))
            ->orderByDesc('published_at')->orderByDesc('id')->first();

        if ($exam === null) {
            return ['title' => 'exams.portal.title', 'lines' => [['label' => 'exams.portal.latest', 'value_key' => 'exams.portal.none', 'tone' => 'muted']]];
        }

        $school = School::query()->findOrFail($this->context->idOrFail());

        if ($this->lock->isLocked($school, $student->id)) {
            return ['title' => 'exams.portal.title', 'lines' => [['label' => 'exams.portal.latest', 'value' => $exam->name]], 'note' => 'exams.portal.held'];
        }

        $section = Section::query()->with('schoolClass')->findOrFail($place->section_id);
        $row = null;

        foreach ((array) ($this->results->exam($exam, $section)['rows'] ?? []) as $candidate) {
            if (is_array($candidate) && is_array($candidate['student'] ?? null) && ($candidate['student']['id'] ?? null) === $student->ulid) {
                $row = $candidate;
            }
        }

        $lines = [['label' => 'exams.portal.latest', 'value' => $exam->name]];
        $row ??= [];
        $average = is_numeric($row['average'] ?? null) ? (float) $row['average'] : null;
        $grade = is_string($row['grade'] ?? null) ? $row['grade'] : null;
        $rank = is_int($row['rank'] ?? null) ? $row['rank'] : null;

        if ($average !== null) {
            $lines[] = ['label' => 'exams.portal.average', 'value' => number_format($average, 1).'%'.($grade !== null ? ' · '.$grade : ''),
                'tone' => ($row['pass'] ?? null) === false ? 'bad' : 'good'];
        }

        if ($rank !== null && $this->settings->bool('exams.show_rank') && $this->settings->bool('exams.parents_see_rank')) {
            $lines[] = ['label' => 'exams.portal.position', 'value' => (string) $rank];
        }

        return ['title' => 'exams.portal.title', 'lines' => $lines, 'link' => '/portal/results/'.$student->ulid];
    }
}
