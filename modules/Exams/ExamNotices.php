<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Notify\Message;
use App\Notify\Notifier;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/**
 * Parents hear when results are published (students with a mark in the exam) and when a report
 * card is published, about their own children only. Returns say whose parents were told.
 */
final class ExamNotices
{
    public const RESULTS = 'exams.results';

    public const REPORT_CARD = 'exams.report_card';

    public function __construct(
        private readonly Notifier $notifier,
        private readonly Families $families,
    ) {}

    public function results(Exam $exam): int
    {
        $students = array_values(Mark::query()->whereIn('exam_subject_id', ExamSubject::query()->where('exam_id', $exam->id)->select('id'))
            ->distinct()->pluck('student_id')->map(fn ($id): int => (int) $id)->all());

        return count($this->tell(self::RESULTS, $students, fn (Student $s): Message => Message::lang('exams.notify.results_title', 'exams.notify.results_body',
            ['name' => $this->name($s), 'exam' => $exam->name])));
    }

    /**
     * @param  list<int>  $studentIds  students whose cards were just published
     * @return list<int> the students whose parents were told
     */
    public function reportCards(array $studentIds, AcademicYear $year, ?Term $term): array
    {
        return $this->tell(self::REPORT_CARD, $studentIds, fn (Student $s): Message => $term === null
            ? Message::lang('exams.notify.report_card_title', 'exams.notify.report_card_year_body', ['name' => $this->name($s), 'year' => $year->name])
            : Message::lang('exams.notify.report_card_title', 'exams.notify.report_card_term_body',
                ['name' => $this->name($s), 'term' => $term->name, 'year' => $year->name]));
    }

    /**
     * @param  list<int>  $studentIds
     * @param  callable(Student): Message  $message
     * @return list<int> the students whose parents were told
     */
    private function tell(string $type, array $studentIds, callable $message): array
    {
        $parents = $this->families->parentsByStudent(array_values(array_unique($studentIds)));
        $told = [];

        foreach (Student::query()->whereIn('id', array_keys($parents))->orderBy('id')->get(['id', 'first_name', 'last_name']) as $student) {
            if ($this->notifier->send($type, $parents[$student->id], $message($student)) > 0) {
                $told[] = $student->id;
            }
        }

        return $told;
    }

    private function name(Student $student): string
    {
        return trim($student->first_name.' '.$student->last_name);
    }
}
