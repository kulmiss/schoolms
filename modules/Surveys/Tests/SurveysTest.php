<?php

declare(strict_types=1);

namespace Modules\Surveys\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Surveys\Models\SurveyResponse;
use Tests\TestCase;

/** Surveys for parents: making, sending, one answer per family, anonymous totals (Phase 6 step 10, D149–D152). */
final class SurveysTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    private User $teacher;

    /** Parent of Amina and Brian (two children). */
    private User $mary;

    /** Parent of Chebet (Grade 8). */
    private User $ruth;

    private SchoolClass $grade7;

    private Section $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->mary = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Mary Otieno']));
        $this->ruth = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Ruth Chebet']));

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $this->grade7 = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $grade8 = SchoolClass::factory()->create(['name' => 'Grade 8']);
            $this->a = Section::factory()->create(['class_id' => $this->grade7->id, 'name' => 'A']);
            $b = Section::factory()->create(['class_id' => $this->grade7->id, 'name' => 'B']);
            $c = Section::factory()->create(['class_id' => $grade8->id, 'name' => 'A']);
            $mother = Guardian::factory()->create(['user_id' => $this->mary->id]);
            $other = Guardian::factory()->create(['user_id' => $this->ruth->id]);

            foreach ([['Amina', $this->a, $mother], ['Brian', $b, $mother], ['Chebet', $c, $other]] as [$name, $section, $guardian]) {
                $student = Student::factory()->create(['first_name' => $name]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function make(array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/surveys', $extra + ['title' => 'School lunch', 'intro' => 'Help us plan.', 'anonymous' => true,
            'closes_on' => '2026-10-27', 'targets' => [['kind' => 'class', 'id' => $this->grade7->ulid]],
            'questions' => [
                ['kind' => 'one', 'text' => 'Does your child eat at school?', 'choices' => ['Yes', 'No'], 'required' => true],
                ['kind' => 'many', 'text' => 'Which days?', 'choices' => ['Mon', 'Tue', 'Wed']],
                ['kind' => 'rating', 'text' => 'How good is the food?', 'required' => true],
                ['kind' => 'text', 'text' => 'Anything else?'],
            ]]);
    }

    /**
     * @return array<string, int> question text => id
     */
    private function ids(string $survey): array
    {
        return array_column($this->getJson("/api/v1/surveys/$survey/form")->assertOk()->json('questions'), 'id', 'text');
    }

    public function test_only_the_office_makes_surveys_and_bad_input_is_refused(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->make()->assertForbidden();

        $this->switchTo($this->principal)->fromApp();
        $this->make(['questions' => []])->assertUnprocessable();
        $this->make(['questions' => [['kind' => 'one', 'text' => 'Pick', 'choices' => ['Yes', ' yes ']]]])->assertUnprocessable()
            ->assertJsonFragment(['questions.0' => ['Question 1: write 2 to 10 different choices.']]);
        $this->make(['questions' => [['kind' => 'essay', 'text' => 'x']]])->assertUnprocessable();
        $this->make(['closes_on' => '2026-10-19'])->assertUnprocessable()->assertJsonPath('errors.closes_on.0', 'The last day must be from today to 90 days ahead.');
        $this->make(['closes_on' => '2027-01-19'])->assertUnprocessable();
        $this->make(['targets' => [['kind' => 'section', 'id' => 'nope']]])->assertUnprocessable()->assertJsonPath('errors.targets.0', 'Choose who gets the survey.');
        $this->make(['title' => ' '])->assertUnprocessable();
        $this->make(['closes_on' => '2027-01-18'])->assertCreated()->assertJsonPath('to', ['Grade 7'])->assertJsonPath('sent_at', null);
    }

    public function test_sending_reaches_each_parent_once_and_locks_the_survey(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->make()->json('id');
        // A draft can be changed; parents see nothing yet.
        $this->putJson("/api/v1/surveys/$id", ['title' => 'Lunch', 'anonymous' => true, 'closes_on' => '2026-10-27',
            'targets' => [['kind' => 'class', 'id' => $this->grade7->ulid]], 'questions' => [['kind' => 'rating', 'text' => 'Food?']]])->assertOk();

        // Mary has two children in Grade 7: one survey, one alert (D151).
        $this->postJson("/api/v1/surveys/$id/send")->assertOk()->assertJsonPath('sent', 1);
        $this->postJson("/api/v1/surveys/$id/send")->assertUnprocessable();
        $this->putJson("/api/v1/surveys/$id", ['title' => 'Again', 'anonymous' => true, 'closes_on' => '2026-10-27',
            'targets' => [['kind' => 'school']], 'questions' => [['kind' => 'rating', 'text' => 'Food?']]])->assertUnprocessable()
            ->assertJsonPath('errors.survey.0', 'A survey cannot be changed after it is sent.');
        $told = fn (User $u): array => $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $u->id)->pluck('title')->all());
        $this->assertSame(['New survey: Lunch'], $told($this->mary));
        $this->assertSame([], $told($this->ruth));

        // Nobody to send to.
        $empty = $this->make(['targets' => [['kind' => 'section', 'id' => $this->inSchool($this->school,
            fn () => Section::factory()->create(['class_id' => $this->grade7->id, 'name' => 'C'])->ulid)]]])->json('id');
        $this->postJson("/api/v1/surveys/$empty/send")->assertUnprocessable()->assertJsonPath('errors.targets.0', 'No parents would get this survey. Choose other classes.');

        $this->switchTo($this->ruth)->fromApp();
        $this->getJson("/api/v1/surveys/$id/form")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/surveys/mine')->assertOk()->json('data'));
    }

    public function test_a_parent_answers_once_and_anonymous_totals_name_nobody(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->make(['targets' => [['kind' => 'school']]])->json('id');
        $this->postJson("/api/v1/surveys/$id/send")->assertOk()->assertJsonPath('sent', 2);

        $this->switchTo($this->mary)->fromApp();
        $this->assertSame([['School lunch', true, false]], array_map(fn (array $s): array => [$s['title'], $s['open'], $s['answered']],
            $this->getJson('/api/v1/surveys/mine')->json('data')));
        $this->assertSame([['label' => 'surveys.portal.waiting', 'value' => '1', 'tone' => 'bad']],
            collect($this->getJson('/api/v1/portal')->json('cards'))->firstWhere('key', 'surveys.home')['lines'] ?? null);
        $q = $this->ids($id);
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Does your child eat at school?'] => 0]])->assertUnprocessable()
            ->assertJsonFragment(['answers.'.$q['How good is the food?'] => ['Please answer “How good is the food?”.']]);
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Does your child eat at school?'] => 0, $q['How good is the food?'] => 6]])
            ->assertUnprocessable();
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Does your child eat at school?'] => 0, $q['Which days?'] => [0, 2, 2],
            $q['How good is the food?'] => 4, $q['Anything else?'] => ' more fruit ']])->assertOk();
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Does your child eat at school?'] => 1, $q['How good is the food?'] => 1]])
            ->assertUnprocessable()->assertJsonPath('errors.survey.0', 'You have already answered this survey.');
        $this->assertNull(collect($this->getJson('/api/v1/portal')->json('cards'))->firstWhere('key', 'surveys.home'));

        $this->switchTo($this->ruth)->fromApp();
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Does your child eat at school?'] => 1, $q['How good is the food?'] => 2,
            $q['Anything else?'] => 'Bigger portions']])->assertOk();

        $this->switchTo($this->principal)->fromApp();
        $r = $this->getJson("/api/v1/surveys/$id/results")->assertOk()->json();
        $this->assertSame([true, 2, 2, null], [$r['anonymous'], $r['recipients'], $r['answered'], $r['responses']]);
        $this->assertSame([['text' => 'Yes', 'count' => 1], ['text' => 'No', 'count' => 1]], $r['questions'][0]['choices']);
        $this->assertSame([1, 0, 1], array_column($r['questions'][1]['choices'], 'count'));
        $this->assertSame([3, [0, 1, 0, 1, 0]], [$r['questions'][2]['average'], $r['questions'][2]['counts']]);
        $this->assertSame(['Bigger portions', 'more fruit'], $r['questions'][3]['texts']);
        $this->assertSame([[null, null, null], [null, null, null]], $this->inSchool($this->school, fn (): array => SurveyResponse::query()->get()
            ->map(fn (SurveyResponse $r): array => [$r->user_id, $r->getRawOriginal('created_at'), $r->getRawOriginal('updated_at')])->all()),
            'Anonymous answers keep no person and no time (D150).');
    }

    public function test_with_names_and_after_the_last_day(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->make(['anonymous' => false, 'closes_on' => '2026-10-20', 'targets' => [['kind' => 'section', 'id' => $this->a->ulid]],
            'questions' => [['kind' => 'rating', 'text' => 'Food?', 'required' => true]]])->json('id');
        $this->postJson("/api/v1/surveys/$id/send")->assertOk();

        $this->switchTo($this->mary)->fromApp();
        $q = $this->ids($id);
        $this->postJson("/api/v1/surveys/$id/answer", ['answers' => [$q['Food?'] => 5]])->assertOk();
        $this->switchTo($this->principal)->fromApp();
        $this->assertSame([['name' => 'Mary Otieno', 'answers' => [$q['Food?'] => 5]]], $this->getJson("/api/v1/surveys/$id/results")->json('responses'));

        // The day after the last day (school time): closed.
        $second = $this->make(['closes_on' => '2026-10-20', 'targets' => [['kind' => 'section', 'id' => $this->a->ulid]],
            'questions' => [['kind' => 'rating', 'text' => 'Again?']]])->json('id');
        $this->postJson("/api/v1/surveys/$second/send")->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-10-21 00:00:00', 'Africa/Nairobi'));
        $this->switchTo($this->mary)->fromApp();
        $this->assertFalse($this->getJson("/api/v1/surveys/$second/form")->assertOk()->json('open'));
        $this->postJson("/api/v1/surveys/$second/answer", ['answers' => []])->assertUnprocessable()->assertJsonPath('errors.survey.0', 'This survey is closed.');
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'surveys', false);
        $this->actingAs($this->principal)->fromApp();
        $this->getJson('/api/v1/surveys')->assertForbidden();
        $this->switchTo($this->mary)->fromApp();
        $this->getJson('/api/v1/surveys/mine')->assertForbidden();
    }
}
