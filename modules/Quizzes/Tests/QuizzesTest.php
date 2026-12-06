<?php

declare(strict_types=1);

namespace Modules\Quizzes\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Notifications\Models\UserNotification;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizAttempt;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentSubject;
use Tests\TestCase;

/** Quizzes: bank, setting, taking, timer, tries, answers after closing, tab leaves, portal (Phase 6 step 8). */
final class QuizzesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    /** Class teacher of 7A. */
    private User $teacher;

    /** Teaches French in 7B only. */
    private User $french;

    private User $amina;

    /** @var array<string, User> */
    private array $parents = [];

    /** @var array<string, Student> */
    private array $students = [];

    private Section $a;

    private Section $b;

    private Subject $maths;

    private Subject $frenchSubject;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 20 October 2026, 10:00 in Nairobi (07:00 UTC).
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->french = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->amina = $this->withRole($this->school, DefaultRoles::STUDENT);

        foreach (['amina', 'brian', 'chebet'] as $key) {
            $this->parents[$key] = $this->withRole($this->school, DefaultRoles::PARENT);
        }

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $class = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $this->a = Section::factory()->create(['class_id' => $class->id, 'name' => 'A',
                'class_teacher_id' => Membership::query()->where('user_id', $this->teacher->id)->value('id')]);
            $this->b = Section::factory()->create(['class_id' => $class->id, 'name' => 'B']);
            $this->maths = Subject::factory()->create(['name' => 'Mathematics']);
            $this->frenchSubject = Subject::factory()->create(['name' => 'French']);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $this->maths->id, 'is_elective' => false]);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $this->frenchSubject->id, 'is_elective' => true]);
            TeacherAssignment::query()->create(['membership_id' => Membership::query()->where('user_id', $this->french->id)->value('id'),
                'section_id' => $this->b->id, 'subject_id' => $this->frenchSubject->id]);

            foreach (['amina' => $this->a, 'brian' => $this->a, 'chebet' => $this->b] as $key => $section) {
                $student = Student::factory()->create(['first_name' => ucfirst($key), 'last_name' => 'Otieno',
                    'user_id' => $key === 'amina' ? $this->amina->id : null]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id,
                    'guardian_id' => Guardian::factory()->create(['user_id' => $this->parents[$key]->id])->id]);
                $this->students[$key] = $student;
            }

            foreach (['amina', 'chebet'] as $key) {
                StudentSubject::factory()->create(['student_id' => $this->students[$key]->id, 'subject_id' => $this->frenchSubject->id, 'academic_year_id' => $year->id]);
            }
        });
    }

    /**
     * Four Maths questions worth 1 + 2 + 1 + 1 = 5 points. Returns their ids, in order.
     *
     * @return list<string>
     */
    private function mathsBank(): array
    {
        return [
            $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->maths->ulid, 'kind' => 'choice', 'text' => '2 + 2?', 'choices' => ['3', '4', '5'],
                'correct' => 1])->assertCreated()->json('id'),
            $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->maths->ulid, 'kind' => 'number', 'text' => 'Half of 7?', 'value' => '3.5',
                'points' => 2])->assertCreated()->json('id'),
            $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->maths->ulid, 'kind' => 'truefalse', 'text' => '10 is odd.', 'is_true' => false])
                ->assertCreated()->json('id'),
            $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->maths->ulid, 'kind' => 'short', 'text' => 'A shape with 3 sides?',
                'accepted' => ['triangle']])->assertCreated()->json('id'),
        ];
    }

    /**
     * @param  list<string>  $questions
     * @param  array<string, mixed>  $extra
     */
    private function setQuiz(array $questions, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/quizzes', $extra + ['sections' => [$this->a->ulid], 'subject' => $this->maths->ulid, 'title' => 'Numbers check',
            'opens_at' => '2026-10-20 10:00', 'closes_at' => '2026-10-21 18:00', 'minutes' => 20, 'attempts' => 1, 'shuffle' => true,
            'questions' => $questions]);
    }

    /**
     * @param  array<string, mixed>  $attempt
     * @return array<string, mixed> question text => item id
     */
    private function byText(array $attempt): array
    {
        return array_column($attempt['questions'], 'id', 'text');
    }

    public function test_the_bank_belongs_to_the_subjects_a_teacher_teaches(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $ids = $this->mathsBank();
        $this->assertSame(['2 + 2?', 'Half of 7?', '10 is odd.', 'A shape with 3 sides?'],
            array_column($this->getJson('/api/v1/quizzes/bank?subject='.$this->maths->ulid)->assertOk()->json('data'), 'text'));

        // The French teacher (7B French only) cannot use Maths, but can use French.
        $this->switchTo($this->french)->fromApp();
        $this->getJson('/api/v1/quizzes/bank?subject='.$this->maths->ulid)->assertNotFound();
        $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->maths->ulid, 'kind' => 'truefalse', 'text' => 'x', 'is_true' => true])
            ->assertUnprocessable()->assertJsonPath('errors.subject.0', 'This subject cannot be found.');
        $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->frenchSubject->ulid, 'kind' => 'short', 'text' => 'Hello in French?',
            'accepted' => ['bonjour', 'salut']])->assertCreated();
        $this->putJson("/api/v1/quizzes/bank/{$ids[0]}", ['kind' => 'truefalse', 'text' => 'x', 'is_true' => true])->assertForbidden();

        // Only who made it, or the principal, changes it.
        $this->switchTo($this->principal)->fromApp();
        $this->putJson("/api/v1/quizzes/bank/{$ids[0]}", ['kind' => 'choice', 'text' => '2 + 3?', 'choices' => ['5', '6'], 'correct' => 0])
            ->assertOk()->assertJsonPath('answer', 0)->assertJsonPath('choices', ['5', '6']);
        $this->deleteJson("/api/v1/quizzes/bank/{$ids[3]}")->assertOk();
        $this->assertCount(3, $this->getJson('/api/v1/quizzes/bank?subject='.$this->maths->ulid)->json('data'));
    }

    public function test_setting_a_quiz_checks_everything_and_tells_students_and_parents(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $ids = $this->mathsBank();

        $this->setQuiz($ids, ['sections' => [$this->b->ulid]])->assertUnprocessable()->assertJsonPath('errors.sections.0', 'You may only set quizzes for what you teach.');
        $this->setQuiz($ids, ['opens_at' => '2026-10-19 09:00'])->assertUnprocessable()->assertJsonPath('errors.opens_at.0',
            'The quiz must open between yesterday and one year ahead.');
        $this->setQuiz($ids, ['closes_at' => '2026-10-20 10:00'])->assertUnprocessable()->assertJsonPath('errors.closes_at.0',
            'The quiz must close after it opens, in the future, and within 90 days.');
        $this->setQuiz($ids, ['closes_at' => '2027-01-19 10:01'])->assertUnprocessable();
        $this->setQuiz($ids, ['closes_at' => '2026-10-21 25:00'])->assertUnprocessable()->assertJsonPath('errors.closes_at.0', 'Choose a day and a time.');
        $this->setQuiz([...$ids, $ids[0]])->assertUnprocessable()->assertJsonPath('errors.questions.0', 'Choose 1 to 100 questions.');
        $this->setQuiz(['nope'])->assertUnprocessable()->assertJsonPath('errors.questions.0', 'Some questions cannot be used for this subject.');
        $this->setQuiz($ids, ['attempts' => 6])->assertUnprocessable();
        $this->setQuiz($ids, ['title' => '  '])->assertUnprocessable();
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => Quiz::query()->count()));

        $id = $this->setQuiz($ids)->assertCreated()->json('id');
        $told = fn (User $u): array => $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $u->id)
            ->get()->map(fn (UserNotification $n): array => [$n->type, $n->title])->all());
        $this->assertSame([['quizzes.set_parent', 'New quiz: Mathematics']], $told($this->parents['amina']));
        $this->assertSame([['quizzes.set_parent', 'New quiz: Mathematics']], $told($this->parents['brian']));
        $this->assertSame([['quizzes.set_student', 'New quiz: Mathematics']], $told($this->amina));
        $this->assertSame([], $told($this->parents['chebet']));

        // Stored in UTC; shown back in school time.
        $quiz = $this->getJson("/api/v1/quizzes/$id")->assertOk()->json();
        $this->assertSame(['2026-10-20T07:00:00Z', '2026-10-21T15:00:00Z', '2026-10-20 10:00', '2026-10-21 18:00', 'open', 4, 'Tom Teacher', ['Grade 7 A']],
            [$quiz['opens_at'], $quiz['closes_at'], $quiz['opens_local'], $quiz['closes_local'], $quiz['state'], $quiz['questions'], $quiz['by'], $quiz['sections']]);

        // Other teachers who do not teach 7A do not see it.
        $this->switchTo($this->french)->fromApp();
        $this->getJson("/api/v1/quizzes/$id")->assertNotFound();
        $this->getJson("/api/v1/quizzes/$id/results")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/quizzes')->assertOk()->json('data'));
    }

    public function test_a_student_takes_it_and_sees_the_answers_only_after_it_closes(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->setQuiz($this->mathsBank(), ['attempts' => 2])->json('id');

        $this->switchTo($this->amina)->fromApp();
        $list = $this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->assertOk()->json('data.0');
        $this->assertSame(['Numbers check', 'open', true, null], [$list['title'], $list['state'], $list['can_start'], $list['running']]);

        $attempt = $this->postJson("/api/v1/quizzes/$id/start")->assertCreated()->json();
        $this->assertSame(['2026-10-20T07:20:00Z', 5, false, null], [$attempt['due_at'], $attempt['total'], $attempt['finished'], $attempt['score']]);
        $choice = collect($attempt['questions'])->firstWhere('kind', 'choice');
        $this->assertEqualsCanonicalizing([['value' => 0, 'text' => '3'], ['value' => 1, 'text' => '4'], ['value' => 2, 'text' => '5']], $choice['choices']);
        $this->assertNull($choice['answer'], 'No right answers while taking it.');
        $this->assertStringNotContainsString('triangle', (string) json_encode($attempt));

        // Starting again goes back to the same attempt.
        $this->assertSame($attempt['id'], $this->postJson("/api/v1/quizzes/$id/start")->assertCreated()->json('id'));

        $q = $this->byText($attempt);
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['2 + 2?'] => 1, $q['Half of 7?'] => '3,5',
            $q['10 is odd.'] => true, $q['A shape with 3 sides?'] => ' Triangle ', 999999 => 'ignored']])->assertOk()->assertJsonPath('saved', 4);
        // Changed mind: 10 is not odd.
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['10 is odd.'] => false]])->assertOk();
        $done = $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/submit")->assertOk()->json();
        $this->assertSame([true, 5, 5, false], [$done['finished'], $done['score'], $done['total'], $done['answers_shown']]);
        $this->assertNull($done['questions'][0]['answer']);
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['2 + 2?'] => 0]])->assertUnprocessable();
        $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/submit")->assertOk()->assertJsonPath('score', 5);

        // A second try; then no more.
        $second = $this->postJson("/api/v1/quizzes/$id/start")->assertCreated()->json();
        $this->assertSame(2, $second['number']);
        $this->postJson("/api/v1/quizzes/attempts/{$second['id']}/submit")->assertOk()->assertJsonPath('score', 0);
        $this->postJson("/api/v1/quizzes/$id/start")->assertUnprocessable()->assertJsonPath('errors.quiz.0', 'You have used all your tries for this quiz.');

        // After closing: the answers, and which were right.
        $this->travelTo(CarbonImmutable::parse('2026-10-21 18:00:00', 'Africa/Nairobi'));
        $after = $this->getJson("/api/v1/quizzes/attempts/{$attempt['id']}")->assertOk()->json();
        $this->assertTrue($after['answers_shown']);
        $this->assertSame([true, true, true, true], array_column($after['questions'], 'right'));
        $this->assertSame(['triangle'], collect($after['questions'])->firstWhere('kind', 'short')['answer']);
        $this->postJson("/api/v1/quizzes/$id/start")->assertUnprocessable()->assertJsonPath('errors.quiz.0', 'This quiz is not open now.');

        // The parent sees it; another parent does not; the parent cannot answer.
        $this->switchTo($this->parents['amina'])->fromApp();
        $this->getJson("/api/v1/quizzes/attempts/{$attempt['id']}")->assertOk()->assertJsonPath('own', false);
        $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/submit")->assertNotFound();
        $this->assertSame([5, 0], array_column($this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->json('data.0.tries'), 'score'));
        $this->switchTo($this->parents['brian'])->fromApp();
        $this->getJson("/api/v1/quizzes/attempts/{$attempt['id']}")->assertNotFound();
        $this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->assertNotFound();
    }

    public function test_the_timer_and_the_tab_leaves(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->setQuiz($this->mathsBank(), ['minutes' => 10])->json('id');

        $this->switchTo($this->amina)->fromApp();
        $attempt = $this->postJson("/api/v1/quizzes/$id/start")->json();
        $q = $this->byText($attempt);
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['Half of 7?'] => '3.5']])->assertOk();
        $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/left")->assertOk()->assertJsonPath('tab_leaves', 1);
        $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/left")->assertOk()->assertJsonPath('tab_leaves', 2);

        // Within the 30-second grace, answers are still taken.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:10:30', 'Africa/Nairobi'));
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['10 is odd.'] => false]])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:10:31', 'Africa/Nairobi'));
        $this->putJson("/api/v1/quizzes/attempts/{$attempt['id']}/answers", ['answers' => [$q['2 + 2?'] => 1]])->assertUnprocessable()
            ->assertJsonPath('errors.answers.0', 'The time for this quiz is over.');
        $this->postJson("/api/v1/quizzes/attempts/{$attempt['id']}/left")->assertOk()->assertJsonPath('tab_leaves', 2);

        // Not handed in: marked with what was saved, at the end of the time.
        $seen = $this->getJson("/api/v1/quizzes/attempts/{$attempt['id']}")->assertOk()->json();
        $this->assertSame([true, 3], [$seen['finished'], $seen['score']]);
        $this->assertSame('2026-10-20 07:10:00', $this->inSchool($this->school, fn (): string => (string) QuizAttempt::query()->value('submitted_at')));

        $this->switchTo($this->teacher)->fromApp();
        $rows = $this->getJson("/api/v1/quizzes/$id/results")->assertOk()->assertJsonPath('total', 5)->json('data');
        $this->assertSame([['Amina Otieno', 1, 3, false, 2], ['Brian Otieno', 0, null, false, 0]],
            array_map(fn (array $r): array => [$r['name'], $r['tries'], $r['best'], $r['running'], $r['tab_leaves']], $rows));
    }

    public function test_a_quiz_whose_time_window_ends_first_gets_less_time(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->setQuiz($this->mathsBank(), ['closes_at' => '2026-10-20 10:05', 'minutes' => 20])->json('id');
        $this->switchTo($this->amina)->fromApp();
        $this->assertSame('2026-10-20T07:05:00Z', $this->postJson("/api/v1/quizzes/$id/start")->json('due_at'));
    }

    public function test_changes_before_and_after_it_opens(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $ids = $this->mathsBank();
        $id = $this->setQuiz($ids, ['opens_at' => '2026-10-22 08:00', 'closes_at' => '2026-10-22 09:00'])->json('id');

        $this->switchTo($this->amina)->fromApp();
        $this->assertSame(['upcoming', false], array_values(array_intersect_key(
            $this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->json('data.0'), ['state' => 0, 'can_start' => 0])));
        $this->postJson("/api/v1/quizzes/$id/start")->assertUnprocessable();

        $this->switchTo($this->teacher)->fromApp();
        $change = ['sections' => [$this->a->ulid], 'subject' => $this->maths->ulid, 'title' => 'Renamed', 'opens_at' => '2026-10-22 08:00',
            'closes_at' => '2026-10-22 09:30', 'minutes' => null, 'attempts' => 1, 'shuffle' => false, 'questions' => [$ids[2]]];
        $this->putJson("/api/v1/quizzes/$id", $change)->assertOk();
        $this->assertSame(['Renamed', 1, false], array_values(array_intersect_key($this->getJson("/api/v1/quizzes/$id")->json(),
            ['title' => 0, 'questions' => 0, 'locked' => 0])));

        // Once open, only the closing time changes.
        $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00:00', 'Africa/Nairobi'));
        $this->putJson("/api/v1/quizzes/$id", ['title' => 'Again', 'closes_at' => '2026-10-22 10:00', 'questions' => $ids] + $change)->assertOk();
        $after = $this->getJson("/api/v1/quizzes/$id")->json();
        $this->assertSame(['Renamed', 1, true, '2026-10-22 10:00'], [$after['title'], $after['questions'], $after['locked'], $after['closes_local']]);

        // Others cannot change or delete it; the principal can.
        $this->switchTo($this->french)->fromApp();
        $this->putJson("/api/v1/quizzes/$id", $change)->assertForbidden();
        $this->deleteJson("/api/v1/quizzes/$id")->assertForbidden();
        $this->switchTo($this->principal)->fromApp();
        $this->deleteJson("/api/v1/quizzes/$id")->assertOk();
        $this->switchTo($this->amina)->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->json('data'));
    }

    public function test_an_elective_quiz_is_only_for_those_who_take_it(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $question = $this->postJson('/api/v1/quizzes/bank', ['subject' => $this->frenchSubject->ulid, 'kind' => 'short', 'text' => 'Hello?',
            'accepted' => ['bonjour']])->json('id');
        $id = $this->setQuiz([$question], ['subject' => $this->frenchSubject->ulid, 'sections' => [$this->a->ulid, $this->b->ulid]])->assertCreated()->json('id');
        $this->assertSame(['Amina Otieno', 'Chebet Otieno'], array_column($this->getJson("/api/v1/quizzes/$id/results")->json('data'), 'name'));

        $this->switchTo($this->parents['brian'])->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/quizzes/portal/'.$this->students['brian']->ulid)->json('data'));
    }

    public function test_the_portal_card_and_privacy(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->setQuiz($this->mathsBank())->json('id');

        $this->switchTo($this->parents['amina'])->fromApp();
        $card = fn (): ?array => collect($this->getJson('/api/v1/portal/children/'.$this->students['amina']->ulid)->assertOk()->json('cards'))
            ->firstWhere('key', 'quizzes.child');
        $this->assertSame([['label' => 'quizzes.portal.open', 'value' => '1', 'tone' => 'bad']], $card()['lines'] ?? null);
        $this->assertSame('/portal/quizzes/'.$this->students['amina']->ulid, $card()['link'] ?? null);
        $this->postJson("/api/v1/quizzes/$id/start")->assertNotFound();

        $this->switchTo($this->amina)->fromApp();
        $attempt = $this->postJson("/api/v1/quizzes/$id/start")->json('id');
        $this->postJson("/api/v1/quizzes/attempts/$attempt/submit")->assertOk();
        $this->assertContains('quizzes.child', array_column($this->getJson('/api/v1/portal/me')->json('cards'), 'key'));

        $this->switchTo($this->parents['amina'])->fromApp();
        $this->assertSame(['label' => 'quizzes.portal.score', 'value' => 'Numbers check: 0/5'], $card()['lines'][1] ?? null);

        // Another school cannot reach the attempt or the quiz.
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::PRINCIPAL))->fromApp();
        $this->getJson("/api/v1/quizzes/attempts/$attempt")->assertNotFound();
        $this->getJson("/api/v1/quizzes/$id")->assertNotFound();
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'quizzes', false);
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/quizzes')->assertForbidden();
        $this->switchTo($this->amina)->fromApp();
        $this->getJson('/api/v1/quizzes/portal/'.$this->students['amina']->ulid)->assertForbidden();
        $this->assertNotContains('quizzes.child', array_column($this->getJson('/api/v1/portal/me')->json('cards'), 'key'));
    }
}
