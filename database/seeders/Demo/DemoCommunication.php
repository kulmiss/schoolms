<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Behaviour\BehaviourBook;
use Modules\Homework\HomeworkBook;
use Modules\Messages\Inbox;
use Modules\Notices\NoticeBoard;
use Modules\Quizzes\Models\QuizQuestion;
use Modules\Quizzes\QuizDesk;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Surveys\SurveyDesk;
use RuntimeException;

/**
 * Phase 6 demo data for the school with the demo parent: a student sign-in for the parent's older
 * child, notices, homework, an open quiz, behaviour records, a survey and a message thread — all
 * made through the same services the screens use, so they look exactly like real use.
 */
final class DemoCommunication
{
    public const STUDENT_USERNAME = 'demo.student';

    public function __construct(
        private readonly RoleManager $roles,
        private readonly SchoolSettings $settings,
        private readonly NoticeBoard $notices,
        private readonly HomeworkBook $homework,
        private readonly QuizDesk $quizzes,
        private readonly BehaviourBook $behaviour,
        private readonly SurveyDesk $surveys,
        private readonly Inbox $inbox,
    ) {}

    /**
     * @return array{notices: int, homework: int, quizzes: int, behaviour: int, surveys: int, conversations: int}
     */
    public function fill(School $school, User $owner, User $parent): array
    {
        $principal = $this->user('demo.principal');
        $teacher = $this->user('demo.teacher1');
        $today = CarbonImmutable::now($school->timezone);
        $child = $this->olderChild($parent);
        $section = Section::query()->with('schoolClass')->findOrFail($this->sectionOf($child));

        // The older child signs in too (student portal), and parents hear about behaviour.
        $self = DemoSchoolBuilder::person($child->fullName(), self::STUDENT_USERNAME);
        $membership = Membership::query()->create(['user_id' => $self->id, 'status' => Membership::STATUS_ACTIVE]);
        $this->roles->setRoles($membership, [['role' => $this->roles->roleByKey(DefaultRoles::STUDENT)
            ?? throw new RuntimeException('Missing student role.'), 'branch' => null]], $owner);
        $child->update(['user_id' => $self->id]);
        $this->settings->update(['behaviour.tell_parents' => true, 'messages.parent_teacher' => true]);

        // Notices: one for everyone, one for the demo child's class (other demo parents have no sign-in, so a class
        // without the demo family would reach nobody).
        $this->notices->send($principal, ['title' => 'Mid-term break', 'body' => "School closes for mid-term break next week.\nClasses start again on Monday.",
            'to_parents' => true, 'to_students' => true, 'to_staff' => true, 'targets' => [['kind' => 'school', 'id' => null]]], null);
        $this->notices->send($principal, ['title' => 'Class trip to the museum', 'body' => 'Please sign and return the trip form by Friday.',
            'to_parents' => true, 'to_students' => true, 'to_staff' => false, 'targets' => [['kind' => 'section', 'id' => $section->ulid]]], null);
        $taught = $this->homework->options($teacher)->first();
        $notices = 2;

        // Homework: the teacher's class, and the demo child's class (one due tomorrow, one next week).
        $subject = $this->firstSubject($section);
        $made = 0;

        foreach ([[1, 'Reading: chapter 3', 'Read pages 20 to 28 and write three new words.'], [6, 'Science poster', 'Draw the water cycle on one page.']] as [$days, $title, $details]) {
            $made += count($this->homework->post($principal, ['sections' => [$section->ulid], 'subject' => $subject->ulid, 'title' => $title,
                'details' => $details, 'due_on' => $today->addDays($days)->toDateString()], null));
        }

        if ($taught !== null && $taught['subjects']->isNotEmpty()) {
            $made += count($this->homework->post($teacher, ['sections' => [$taught['section']->ulid], 'subject' => $taught['subjects']->first()->ulid,
                'title' => 'Page 12, sums 1 to 10', 'details' => 'Show your working.', 'due_on' => $today->addDays(2)->toDateString()], null));
        }

        // A quiz open now for the child's class, from a small question bank.
        $questions = [
            ['kind' => 'choice', 'text' => '7 × 8 = ?', 'choices' => ['54', '56', '64'], 'answer' => 1, 'points' => 1],
            ['kind' => 'truefalse', 'text' => 'Every square is a rectangle.', 'choices' => null, 'answer' => true, 'points' => 1],
            ['kind' => 'number', 'text' => 'Half of 15?', 'choices' => null, 'answer' => ['value' => 7.5, 'range' => 0.0], 'points' => 2],
            ['kind' => 'short', 'text' => 'A shape with three sides is a …', 'choices' => null, 'answer' => ['triangle'], 'points' => 1],
            ['kind' => 'choice', 'text' => 'Which is the biggest?', 'choices' => ['0.5', '0.45', '0.405'], 'answer' => 0, 'points' => 1],
        ];
        $bank = array_map(fn (array $q): string => QuizQuestion::query()->create($q + ['subject_id' => $subject->id,
            'created_by' => Membership::query()->where('user_id', $principal->id)->value('id')])->ulid, $questions);
        $this->quizzes->create($principal, ['sections' => [$section->ulid], 'subject' => $subject->ulid, 'title' => 'Quick number check',
            'instructions' => 'Answer all five questions. You have two tries.', 'opens_at' => $today->format('Y-m-d H:i'),
            'closes_at' => $today->addDays(7)->setTime(18, 0)->format('Y-m-d H:i'), 'minutes' => 15, 'attempts' => 2, 'shuffle' => true,
            'questions' => $bank]);

        // Behaviour: a shared merit (parents told) and a staff-only incident.
        $categories = $this->behaviour->categories()->keyBy('name');
        $records = 0;

        foreach ([['Helping others', 'Helped a new pupil find the library.', true], ['Late to class', null, false]] as [$name, $details, $shared]) {
            $records += count($this->behaviour->record($principal, [$child->ulid], ['category' => ($categories->get($name) ?? throw new RuntimeException("Missing behaviour category [$name]."))->ulid,
                'happened_on' => $today->subDays($shared ? 1 : 3)->toDateString(), 'details' => $details, 'staff_note' => $shared ? null : 'Bus was late; no action.',
                'shared' => $shared, 'tell_parents' => $shared]));
        }

        // An anonymous survey for every parent.
        $survey = $this->surveys->save($principal, null, ['title' => 'School lunch', 'intro' => 'Help us plan next term’s lunches. It takes one minute.',
            'anonymous' => true, 'closes_on' => $today->addDays(14)->toDateString(), 'targets' => [['kind' => 'school', 'id' => null]],
            'questions' => [
                ['kind' => 'one', 'text' => 'Does your child eat lunch at school?', 'choices' => ['Every day', 'Some days', 'Never'], 'required' => true],
                ['kind' => 'rating', 'text' => 'How good is the food?', 'required' => true],
                ['kind' => 'many', 'text' => 'What should we add?', 'choices' => ['Fruit', 'Soup', 'Vegetarian dish']],
                ['kind' => 'text', 'text' => 'Anything else?'],
            ]]);
        $this->surveys->send($survey);

        // A message thread: the parent asks the office, the office answers.
        $thread = $this->inbox->start($parent, ['to' => 'office', 'id' => null, 'student' => $child->ulid, 'subject' => 'School bus time',
            'body' => 'Good morning. What time does the school bus leave in the afternoon?']);
        $this->inbox->reply($thread, $principal, 'Good morning. The bus leaves at 4:15 pm every school day.');

        return ['notices' => $notices, 'homework' => $made, 'quizzes' => 1, 'behaviour' => $records, 'surveys' => 1, 'conversations' => 1];
    }

    private function user(string $username): User
    {
        return User::query()->where('username', $username)->first() ?? throw new RuntimeException("Missing demo person [$username].");
    }

    /** The demo parent's child in the highest class (old enough to sign in). */
    private function olderChild(User $parent): Student
    {
        $ids = StudentGuardian::query()->whereIn('guardian_id', Guardian::query()->where('user_id', $parent->id)->select('id'))->pluck('student_id');

        return Student::query()->whereIn('id', $ids)->get()
            ->sortByDesc(fn (Student $s): int => (int) Section::query()->with('schoolClass')->find($this->sectionOf($s))?->schoolClass?->sort)->first()
            ?? throw new RuntimeException('The demo parent has no child.');
    }

    private function sectionOf(Student $student): int
    {
        $year = Enrollments::currentYear() ?? throw new RuntimeException('No current year.');

        return (int) Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->value('section_id');
    }

    private function firstSubject(Section $section): Subject
    {
        return ClassSubject::query()->with('subject')->where('class_id', $section->class_id)->where('is_elective', false)->orderBy('id')->firstOrFail()->subject
            ?? throw new RuntimeException('The demo class has no subject.');
    }
}
