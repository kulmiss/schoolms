<?php

declare(strict_types=1);

namespace Modules\Exams\Dashboard;

use App\Dashboard\InsightSource;
use App\Models\User;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\Mark;
use Modules\Students\Enrollments;

/**
 * "5 students dropping in Mathematics": students whose mark in a subject fell by 10 points or more (as % of the
 * maximum) from the previous published exam of this school year to the latest one. Only real scores count:
 * absent, excused and words-only marks are left out. Leaders: per subject, whole school. Teachers: the classes
 * and subjects they teach (same rule as the results box).
 */
final class DroppingInsights implements InsightSource
{
    /** Points (of 100) a mark must fall to count. */
    public const POINTS = 10;

    /** Lines shown at most; the biggest drops first. */
    public const MAX_LINES = 5;

    public function __construct(private readonly ExamBoard $board) {}

    public function insights(User $viewer): array
    {
        if (! $this->board->sees($viewer)) {
            return [];
        }

        $year = Enrollments::currentYear();
        [$latest, $previous] = $year === null ? [null, null] : Exam::query()->where('academic_year_id', $year->id)->where('status', 'published')
            ->orderByDesc('published_at')->orderByDesc('id')->limit(2)->get()->all() + [null, null];

        if (! $latest instanceof Exam || ! $previous instanceof Exam) {
            return [];
        }

        // Per section and subject: students whose share fell by POINTS or more, compared exactly (no division):
        // before/maxBefore - now/maxNow >= POINTS/100  ⇔  100·before·maxNow - 100·now·maxBefore >= POINTS·maxBefore·maxNow.
        $rows = Mark::query()
            ->join('exam_subjects as es1', 'es1.id', '=', 'marks.exam_subject_id')
            ->join('mark_sheets as ms1', 'ms1.id', '=', 'marks.mark_sheet_id')
            ->join('marks as m2', 'm2.student_id', '=', 'marks.student_id')
            ->join('exam_subjects as es2', fn ($j) => $j->on('es2.id', '=', 'm2.exam_subject_id')->on('es2.subject_id', '=', 'es1.subject_id'))
            ->where('es1.exam_id', $latest->id)->where('es2.exam_id', $previous->id)
            ->where('marks.state', 'scored')->whereNotNull('marks.score')
            ->where('m2.state', 'scored')->whereNotNull('m2.score')
            ->whereRaw('100 * m2.score * es1.max_marks - 100 * marks.score * es2.max_marks >= ? * es1.max_marks * es2.max_marks', [self::POINTS])
            ->groupBy('ms1.section_id', 'es1.subject_id')
            ->selectRaw('ms1.section_id as section, es1.subject_id as subject, COUNT(DISTINCT marks.student_id) as n')
            ->toBase()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $leader = $this->board->leader($viewer);
        $subjects = $this->board->subjects($rows->pluck('subject')->map(intval(...))->unique()->all());
        $counts = [];

        if ($leader) {
            foreach ($rows as $row) {
                $name = $subjects[(int) $row->subject] ?? '—';
                $counts[$name] = ($counts[$name] ?? 0) + (int) $row->n;
            }
        } else {
            $me = $this->board->membershipId($viewer);
            $mine = [];

            foreach ($this->board->cells($latest) as $cell) {
                if ($me !== null && in_array($me, $cell['teachers'], true)) {
                    $mine[$cell['section'].':'.$cell['subject']] = true;
                }
            }

            $sections = $this->board->sections($rows->pluck('section')->map(intval(...))->unique()->all());

            foreach ($rows as $row) {
                if (isset($mine[(int) $row->section.':'.(int) $row->subject])) {
                    $name = ($subjects[(int) $row->subject] ?? '—').', '.(($sections[(int) $row->section] ?? null)?->label() ?? '');
                    $counts[$name] = (int) $row->n;
                }
            }
        }

        // Biggest first; equal counts by name.
        uksort($counts, fn (string $a, string $b): int => [-$counts[$a], $a] <=> [-$counts[$b], $b]);

        $lines = [];

        foreach (array_slice($counts, 0, self::MAX_LINES, true) as $subject => $n) {
            $lines[] = ['label' => 'exams.insight.dropping', 'params' => ['count' => $n, 'subject' => (string) $subject, 'exam' => $latest->name],
                'tone' => 'warn', 'link' => '/exams'];
        }

        return $lines;
    }
}
