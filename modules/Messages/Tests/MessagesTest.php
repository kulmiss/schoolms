<?php

declare(strict_types=1);

namespace Modules\Messages\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Messages\Models\ConversationMessage;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** Parent ↔ school messages (Phase 6 step 4, D120, D130–D133). */
final class MessagesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $principal;

    private User $registrar;

    private User $teacher;

    private User $otherTeacher;

    private User $mother;

    private User $father;

    /** @var array<string, Student> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 20 October 2026, 10:00 in Nairobi: the office is open (Mon–Fri 08:00–16:00).
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['name' => 'Olga Owner']));
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL, User::factory()->create(['name' => 'Grace Principal']));
        $this->registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR, User::factory()->create(['name' => 'Rita Registrar']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->otherTeacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Ola Other']));
        $this->mother = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Mary Otieno']));
        $this->father = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Joe Chebet']));

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $class = SchoolClass::factory()->create(['name' => 'Grade 1']);
            $a = Section::factory()->create(['class_id' => $class->id, 'name' => 'A',
                'class_teacher_id' => Membership::query()->where('user_id', $this->teacher->id)->value('id')]);
            $b = Section::factory()->create(['class_id' => $class->id, 'name' => 'B']);

            foreach (['amina' => [$a, $this->mother], 'chebet' => [$b, $this->father]] as $key => [$section, $parent]) {
                $student = Student::factory()->create(['first_name' => ucfirst($key), 'last_name' => 'Otieno']);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id, 'guardian_id' => Guardian::factory()->create([
                    'first_name' => explode(' ', $parent->name)[0], 'last_name' => explode(' ', $parent->name)[1], 'user_id' => $parent->id])->id]);
                $this->students[$key] = $student;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function start(array $data): TestResponse
    {
        return $this->postJson('/api/v1/messages', $data + ['subject' => 'Bus times', 'body' => 'When does the bus leave?']);
    }

    /**
     * @return list<string> "type | title | body"
     */
    private function told(User $user): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): string => "$n->type | $n->title | $n->body")->all());
    }

    private function guardian(User $parent): string
    {
        return $this->inSchool($this->school, fn (): string => (string) Guardian::query()->where('user_id', $parent->id)->value('ulid'));
    }

    private function settings(bool $teachers): void
    {
        $this->switchTo($this->principal)->fromApp();
        $this->putJson('/api/v1/messages/settings', ['parent_teacher' => $teachers, 'days' => [1, 2, 3, 4, 5], 'from' => '08:00', 'to' => '16:00'])
            ->assertOk();
    }

    public function test_a_parent_writes_to_the_office_and_any_office_person_answers(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $this->getJson('/api/v1/messages/info')->assertOk()->assertJsonPath('parent', true)->assertJsonPath('office', false)
            ->assertJsonPath('hours.open_now', true);
        $id = $this->start(['to' => 'office', 'student' => $this->students['amina']->ulid])->assertCreated()->json('id');

        // The office is told at once (in office hours): owner, principal, registrar; not teachers.
        foreach ([$this->owner, $this->principal, $this->registrar] as $staff) {
            $this->assertSame(['messages.to_staff | New message | From Mary Otieno about "Bus times"'], $this->told($staff));
        }

        $this->assertSame([], $this->told($this->teacher));

        $this->switchTo($this->registrar)->fromApp();
        $this->getJson('/api/v1/messages')->assertOk()->assertJsonPath('data.0.unread', true)->assertJsonPath('data.0.parent', 'Mary Otieno')
            ->assertJsonPath('data.0.student', 'Amina Otieno')->assertJsonPath('data.0.school_side', 'The office');
        $this->postJson("/api/v1/messages/$id/reply", ['body' => 'At 7:15.'])->assertOk()
            ->assertJsonPath('messages.1.from', 'Rita Registrar')->assertJsonPath('messages.1.mine', true);
        $this->getJson('/api/v1/messages')->assertJsonPath('data.0.unread', false);

        // The parent hears at once, and sees the answer.
        $this->assertSame(['messages.to_parent | New message | From Rita Registrar about "Bus times"'], $this->told($this->mother));
        $this->switchTo($this->mother)->fromApp();
        $this->getJson('/api/v1/messages')->assertJsonPath('data.0.unread', true);
        $this->getJson("/api/v1/messages/$id")->assertOk()->assertJsonPath('messages.1.body', 'At 7:15.')->assertJsonPath('can_reply', true);
        $this->getJson('/api/v1/messages')->assertJsonPath('data.0.unread', false);

        // Another parent and a teacher cannot see it.
        foreach ([$this->father, $this->teacher] as $other) {
            $this->switchTo($other)->fromApp();
            $this->getJson("/api/v1/messages/$id")->assertNotFound();
            $this->postJson("/api/v1/messages/$id/reply", ['body' => 'Hi'])->assertNotFound();
            $this->getJson('/api/v1/messages')->assertJsonPath('data', []);
        }
    }

    public function test_staff_alerts_wait_for_office_hours(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-23 17:30:00', 'Africa/Nairobi')); // Friday evening
        $this->actingAs($this->mother)->fromApp();
        $this->getJson('/api/v1/messages/info')->assertJsonPath('hours.open_now', false);
        $this->start(['to' => 'office'])->assertCreated();
        $this->assertSame([], $this->told($this->principal));
        $due = $this->inSchool($this->school, fn () => ConversationMessage::query()->sole()->alert_due_at);
        $this->assertSame('2026-10-26 08:00', $due?->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'), 'Monday morning.');

        $this->travelTo(CarbonImmutable::parse('2026-10-26 07:59:00', 'Africa/Nairobi'));
        $this->artisan('messages:send-alerts')->expectsOutput('Staff told: 0')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-10-26 08:00:00', 'Africa/Nairobi'));
        $this->artisan('messages:send-alerts')->expectsOutput('Staff told: 3')->assertSuccessful();
        $this->artisan('messages:send-alerts')->expectsOutput('Staff told: 0')->assertSuccessful();
        $this->assertCount(1, $this->told($this->principal));
    }

    public function test_parent_teacher_messages_only_when_the_school_allows_and_only_own_students(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $this->getJson('/api/v1/messages/contacts')->assertOk()->assertJsonPath('teachers', []);
        $teacher = $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $this->teacher->id)->value('ulid'));
        $this->start(['to' => 'teacher', 'id' => $teacher])->assertUnprocessable();
        $this->switchTo($this->teacher)->fromApp();
        $this->start(['to' => 'parent', 'id' => $this->guardian($this->mother)])->assertUnprocessable();

        $this->settings(true);
        $this->switchTo($this->mother)->fromApp();
        $this->assertSame([['id' => $teacher, 'name' => 'Tom Teacher', 'children' => [$this->students['amina']->ulid]]],
            $this->getJson('/api/v1/messages/contacts')->json('teachers'));
        $id = $this->start(['to' => 'teacher', 'id' => $teacher, 'student' => $this->students['amina']->ulid])->assertCreated()->json('id');
        $this->assertSame(['messages.to_staff | New message | From Mary Otieno about "Bus times"'], $this->told($this->teacher));
        $this->assertSame([], $this->told($this->registrar), 'Not the office.');
        // Chebet's father: Tom does not teach Chebet.
        $this->switchTo($this->father)->fromApp();
        $this->start(['to' => 'teacher', 'id' => $teacher])->assertUnprocessable();
        // Not his child.
        $this->start(['to' => 'office', 'student' => $this->students['amina']->ulid])->assertUnprocessable()
            ->assertJsonPath('errors.student.0', 'This is not a child of this parent.');

        $this->switchTo($this->teacher)->fromApp();
        $this->postJson("/api/v1/messages/$id/reply", ['body' => 'Happy to help.'])->assertOk();
        $this->start(['to' => 'parent', 'id' => $this->guardian($this->father)])->assertUnprocessable();
        $this->start(['to' => 'parent', 'id' => $this->guardian($this->mother)])->assertCreated();
        $this->assertSame(['Mary Otieno'], array_column($this->getJson('/api/v1/messages/contacts?q=Otieno')->json('parents'), 'name'));
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->getJson("/api/v1/messages/$id")->assertNotFound();

        // Leadership reads every conversation but does not answer for the teacher.
        $this->switchTo($this->principal)->fromApp();
        $this->getJson('/api/v1/messages')->assertJsonPath('data', []);
        $this->assertCount(2, $this->getJson('/api/v1/messages?all=1')->json('data'));
        $this->getJson("/api/v1/messages/$id")->assertOk()->assertJsonPath('can_reply', false);
        $this->postJson("/api/v1/messages/$id/reply", ['body' => 'Hi'])->assertForbidden();

        // The school turns it off: teacher conversations can be read, not answered.
        $this->settings(false);
        $this->switchTo($this->mother)->fromApp();
        $this->getJson("/api/v1/messages/$id")->assertOk()->assertJsonPath('can_reply', false);
        $this->postJson("/api/v1/messages/$id/reply", ['body' => 'Thanks'])->assertForbidden();
    }

    public function test_the_office_starts_a_conversation_with_any_parent(): void
    {
        $this->actingAs($this->registrar)->fromApp();
        $this->assertSame(['Joe Chebet'], array_column($this->getJson('/api/v1/messages/contacts?q=Joe')->json('parents'), 'name'));
        $id = $this->start(['to' => 'parent', 'id' => $this->guardian($this->father), 'student' => $this->students['chebet']->ulid])->assertCreated()->json('id');
        $this->assertSame(['messages.to_parent | New message | From Rita Registrar about "Bus times"'], $this->told($this->father));
        // The other office people see it too.
        $this->switchTo($this->principal)->fromApp();
        $this->getJson("/api/v1/messages/$id")->assertOk()->assertJsonPath('can_reply', true)->assertJsonPath('parent', 'Joe Chebet');
    }

    public function test_students_and_strangers_cannot_write(): void
    {
        $student = $this->withRole($this->school, DefaultRoles::STUDENT);
        $this->actingAs($student)->fromApp();
        $this->start(['to' => 'office'])->assertUnprocessable()->assertJsonPath('errors.to.0', 'You cannot write to this person.');
        $this->getJson('/api/v1/messages')->assertOk()->assertJsonPath('data', []);

        $this->switchTo($this->mother)->fromApp();
        $this->start(['to' => 'office', 'subject' => '  '])->assertUnprocessable();
        $this->start(['to' => 'nobody'])->assertUnprocessable();
        $this->start(['to' => 'office', 'student' => 'nope'])->assertUnprocessable();

        // Another school's conversation is not found.
        $other = $this->makeSchool();
        $mum = $this->withRole($other, DefaultRoles::PARENT);
        $this->switchTo($mum)->fromApp();
        $this->switchTo($this->mother)->fromApp();
        $id = $this->start(['to' => 'office'])->assertCreated()->json('id');
        $this->switchTo($mum)->fromApp();
        $this->getJson("/api/v1/messages/$id")->assertNotFound();
    }

    public function test_settings(): void
    {
        $this->actingAs($this->registrar)->fromApp();
        $this->getJson('/api/v1/messages/settings')->assertForbidden();
        $this->switchTo($this->principal)->fromApp();
        $this->getJson('/api/v1/messages/settings')->assertOk()->assertExactJson(['parent_teacher' => false, 'days' => [1, 2, 3, 4, 5],
            'from' => '08:00', 'to' => '16:00']);
        $this->putJson('/api/v1/messages/settings', ['parent_teacher' => true, 'days' => [6, 1], 'from' => '09:00', 'to' => '08:00'])
            ->assertJsonValidationErrors('to');
        $this->putJson('/api/v1/messages/settings', ['parent_teacher' => true, 'days' => [8], 'from' => '09:00', 'to' => '12:00'])
            ->assertJsonValidationErrors('days.0');
        $this->putJson('/api/v1/messages/settings', ['parent_teacher' => true, 'days' => [6, 1], 'from' => '09:00', 'to' => '12:00'])
            ->assertOk()->assertJsonPath('days', [1, 6])->assertJsonPath('parent_teacher', true);
        // No days = always open.
        $this->putJson('/api/v1/messages/settings', ['parent_teacher' => false, 'days' => [], 'from' => '09:00', 'to' => '12:00'])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-10-25 23:00:00', 'Africa/Nairobi'));
        $this->getJson('/api/v1/messages/info')->assertJsonPath('hours.open_now', true);
    }
}
