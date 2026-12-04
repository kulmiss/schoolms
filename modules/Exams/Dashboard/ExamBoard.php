<?php

declare(strict_types=1);

namespace Modules\Exams\Dashboard;

use App\Access\Access;
use App\Models\Membership;
use App\Models\User;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\Mark;
use Modules\Students\Enrollments;

/**
 * Results of the latest published exam of this school year, for the dashboard.
 *
 * Average = the mean of every counted mark as a % of its maximum, as on report cards: "absent" counts as 0,
 * "excused" is left out, words-only marks (no score) are left out.
 *
 * Who teaches a subject in a section: the teachers given that subject there; if none, the teachers given the
 * whole section; if none, the class teacher.
 */
final class ExamBoard
{
    public function __construct(private readonly Access $access) {}

    public function latest(): ?Exam
    {
        $year = Enrollments::currentYear();

        return $year === null ? null : Exam::query()->where('academic_year_id', $year->id)->where('status', 'published')
            ->orderByDesc('published_at')->orderByDesc('id')->first();
    }

    public function leader(User $viewer): bool
    {
        return $this->access->can($viewer, 'exams.manage');
    }

    /** Leaders see the whole school; teachers (exams.enter) see what they teach; others nothing. */
    public function sees(User $viewer): bool
    {
        return $this->leader($viewer) || $this->access->can($viewer, 'exams.enter');
    }

    /**
     * One cell per section and subject: the sum of mark percentages and how many marks.
     *
     * @return list<array{section: int, subject: int, sum: float, marks: int, teachers: list<int>}>
     */
    public function cells(Exam $exam): array
    {
        $rows = Mark::query()
            ->join('exam_subjects as es', 'es.id', '=', 'marks.exam_subject_id')
            ->join('mark_sheets as ms', 'ms.id', '=', 'marks.mark_sheet_id')
            ->where('es.exam_id', $exam->id)
            ->where(fn ($q) => $q->where('marks.state', 'absent')->orWhere(fn ($s) => $s->where('marks.state', 'scored')->whereNotNull('marks.score')))
            ->groupBy('ms.section_id', 'es.subject_id', 'es.max_marks')
            ->selectRaw("ms.section_id as section, es.subject_id as subject, es.max_marks as max, SUM(CASE WHEN marks.state = 'absent' THEN 0 ELSE marks.score END) as got, COUNT(*) as n")
            ->toBase()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $sectionIds = $rows->pluck('section')->map(intval(...))->unique()->all();
        $assigned = TeacherAssignment::query()->whereIn('section_id', $sectionIds)->get(['membership_id', 'section_id', 'subject_id']);
        $classTeachers = Section::query()->whereIn('id', $sectionIds)->pluck('class_teacher_id', 'id');
        $cells = [];

        foreach ($rows as $row) {
            $section = (int) $row->section;
            $subject = (int) $row->subject;
            $max = max(1, (int) $row->max);
            $here = $assigned->where('section_id', $section);
            $teachers = $here->where('subject_id', $subject)->pluck('membership_id');
            $teachers = $teachers->isNotEmpty() ? $teachers : $here->whereNull('subject_id')->pluck('membership_id');
            $teachers = $teachers->isNotEmpty() ? $teachers : collect([$classTeachers->get($section)])->filter();
            $cells[] = [
                'section' => $section,
                'subject' => $subject,
                // Sum of the marks' percentages: the marks summed over the same maximum.
                'sum' => (float) $row->got * 100 / $max,
                'marks' => (int) $row->n,
                'teachers' => array_values(array_unique(array_map(intval(...), $teachers->all()))),
            ];
        }

        return $cells;
    }

    /**
     * Average % of a group of cells, one decimal, half up.
     *
     * @param  list<array{sum: float, marks: int}>  $cells
     */
    public static function average(array $cells): ?float
    {
        $marks = array_sum(array_column($cells, 'marks'));

        // Rounded like the report cards (Results): PHP rounding, half away from zero.
        return $marks === 0 ? null : round(array_sum(array_column($cells, 'sum')) / $marks, 1);
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, Section>
     */
    public function sections(array $ids): array
    {
        return Section::query()->with('schoolClass')->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, string>
     */
    public function subjects(array $ids): array
    {
        return Subject::query()->whereIn('id', $ids)->pluck('name', 'id')->map(strval(...))->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function teacherNames(array $ids): array
    {
        return Membership::query()->with('user')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) $m->user?->name])->all();
    }

    public function membershipId(User $viewer): ?int
    {
        return $this->access->membership($viewer)?->id;
    }
}
