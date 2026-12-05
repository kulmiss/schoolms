<?php

declare(strict_types=1);

namespace Modules\Homework\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Schools\SchoolDates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Homework\Models\Homework;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentSubject;
use Tests\TestCase;

/** Homework: who may post, electives, alerts, the day-before reminder, private files, delete, portal (Phase 6 step 7). */
final class HomeworkTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    /** Class teacher of 7A. */
    private User $teacher;

    /** Teaches French in 7B only. */
    private User $french;

    private User $accountant;

    private User $aminaHerself;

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
        // Tuesday 20 October 2026, 10:00 in Nairobi.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL, User::factory()->create(['name' => 'Grace Principal']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->french = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Fatima French']));
        $this->accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->aminaHerself = $this->withRole($this->school, DefaultRoles::STUDENT, User::factory()->create(['name' => 'Amina Otieno']));

        foreach (['amina' => 'Mary Otieno', 'brian' => 'Joe Kamau', 'chebet' => 'Ruth Chebet'] as $key => $name) {
            $this->parents[$key] = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => $name]));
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
                    'user_id' => $key === 'amina' ? $this->aminaHerself->id : null]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id,
                    'guardian_id' => Guardian::factory()->create(['user_id' => $this->parents[$key]->id])->id]);
                $this->students[$key] = $student;
            }

            // Amina and Chebet take French; Brian does not.
            foreach (['amina', 'chebet'] as $key) {
                StudentSubject::factory()->create(['student_id' => $this->students[$key]->id, 'subject_id' => $this->frenchSubject->id, 'academic_year_id' => $year->id]);
            }
        });
    }

    /**
     * @param  list<Section>  $sections
     * @param  array<string, mixed>  $extra
     */
    private function give(array $sections, ?Subject $subject, array $extra = []): TestResponse
    {
        return $this->post('/api/v1/homework', $extra + ['sections' => array_map(fn (Section $s): string => $s->ulid, $sections),
            'subject' => $subject?->ulid, 'title' => 'Page 12, sums 1-10', 'details' => 'Show your working.', 'due_on' => '2026-10-22'],
            ['Accept' => 'application/json']);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> [type, title, body] for one person
     */
    private function told(User $user): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): array => [$n->type, $n->title, $n->body])->all());
    }

    private function day(string $date): string
    {
        return SchoolDates::day($this->school->fresh() ?? $this->school, $date);
    }

    public function test_the_class_teacher_posts_and_students_and_parents_are_told(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths)->assertCreated()->assertJsonPath('count', 1);

        $body = 'Page 12, sums 1-10 — due '.$this->day('2026-10-22').'.';
        $this->assertSame([['homework.posted_parent', 'New homework: Mathematics', $body]], $this->told($this->parents['amina']));
        $this->assertSame([['homework.posted_parent', 'New homework: Mathematics', $body]], $this->told($this->parents['brian']));
        $this->assertSame([['homework.posted_student', 'New homework: Mathematics', $body]], $this->told($this->aminaHerself));
        $this->assertSame([], $this->told($this->parents['chebet']), 'Another section.');

        $row = $this->getJson('/api/v1/homework')->assertOk()->json('data.0');
        $this->assertSame(['Page 12, sums 1-10', 'Show your working.', 'Mathematics', 'Grade 7 A', '2026-10-20', '2026-10-22', false, 'Tom Teacher', true],
            [$row['title'], $row['details'], $row['subject'], $row['section'], $row['set_on'], $row['due_on'], $row['has_file'], $row['by'], $row['can_delete']]);

        // With no subject, the title says so plainly.
        $this->give([$this->a], null, ['title' => 'Read a story'])->assertCreated();
        $this->assertSame(['homework.posted_parent', 'New homework', 'Read a story — due '.$this->day('2026-10-22').'.'], $this->told($this->parents['brian'])[1]);
    }

    public function test_an_elective_reaches_only_the_students_who_take_it(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $this->give([$this->a, $this->b], $this->frenchSubject)->assertCreated()->assertJsonPath('count', 2);

        $this->assertCount(1, $this->told($this->parents['amina']));
        $this->assertCount(1, $this->told($this->parents['chebet']));
        $this->assertSame([], $this->told($this->parents['brian']), 'Brian does not take French.');

        $this->switchTo($this->parents['brian'])->fromApp();
        $this->getJson('/api/v1/homework/portal/'.$this->students['brian']->ulid)->assertOk()->assertJsonPath('data', []);
        $this->switchTo($this->parents['amina'])->fromApp();
        $this->assertSame(['French'], array_column($this->getJson('/api/v1/homework/portal/'.$this->students['amina']->ulid)->assertOk()->json('data'), 'subject'));
    }

    public function test_teachers_post_only_for_what_they_teach(): void
    {
        $this->actingAs($this->french)->fromApp();
        $this->assertSame([['id' => $this->b->ulid, 'name' => 'Grade 7 B', 'subjects' => [['id' => $this->frenchSubject->ulid, 'name' => 'French']]]],
            $this->getJson('/api/v1/homework/options')->assertOk()->json('sections'));
        $this->give([$this->b], $this->frenchSubject)->assertCreated();
        $this->give([$this->b], $this->maths)->assertUnprocessable()->assertJsonPath('errors.sections.0', 'You may only post homework for what you teach.');
        $this->give([$this->a], $this->frenchSubject)->assertUnprocessable();

        // The class teacher: every subject of 7A, nothing in 7B.
        $this->switchTo($this->teacher)->fromApp();
        $this->assertSame([$this->a->ulid], array_column($this->getJson('/api/v1/homework/options')->json('sections'), 'id'));
        $this->assertSame(['French', 'Mathematics'], array_column($this->getJson('/api/v1/homework/options')->json('sections.0.subjects'), 'name'));
        $this->give([$this->a, $this->b], $this->maths)->assertUnprocessable();
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => Homework::query()->where('section_id', $this->a->id)->count()), 'All or nothing.');

        // Each teacher's list: own sections only.
        $this->assertSame([], $this->getJson('/api/v1/homework')->assertOk()->json('data'));
        $this->switchTo($this->principal)->fromApp();
        $this->assertSame(['Grade 7 B'], array_column($this->getJson('/api/v1/homework')->json('data'), 'section'));

        // No right: no entry.
        $this->switchTo($this->accountant)->fromApp();
        $this->give([$this->a], $this->maths)->assertForbidden();
        $this->getJson('/api/v1/homework')->assertForbidden();
    }

    public function test_bad_input_is_refused(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-19'])->assertUnprocessable()
            ->assertJsonPath('errors.due_on.0', 'The due day must be from today to six months ahead.');
        $this->give([$this->a], $this->maths, ['due_on' => '2027-04-19'])->assertUnprocessable();
        $this->give([$this->a], $this->maths, ['due_on' => '2027-04-18'])->assertCreated();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-20'])->assertCreated();
        $this->give([$this->a], $this->maths, ['title' => '   '])->assertUnprocessable();
        $this->give([$this->a], $this->maths, ['sections' => ['nope']])->assertUnprocessable()->assertJsonPath('errors.sections.0', 'One of the classes cannot be found.');
        $this->give([$this->a], $this->maths, ['subject' => 'nope'])->assertUnprocessable()->assertJsonPath('errors.subject.0', 'This subject cannot be found.');
        $this->give([], $this->maths)->assertUnprocessable();
        $this->assertSame(2, $this->inSchool($this->school, fn (): int => Homework::query()->count()));
    }

    public function test_the_day_before_reminder_comes_once_at_the_schools_hour(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-21'])->assertCreated();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-22', 'title' => 'Later'])->assertCreated();
        $due = fn (User $u): array => array_values(array_filter($this->told($u), fn (array $n): bool => str_starts_with($n[0], 'homework.due')));

        $this->travelTo(CarbonImmutable::parse('2026-10-20 16:59:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 0')->assertSuccessful();

        $this->travelTo(CarbonImmutable::parse('2026-10-20 17:00:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 3')->assertSuccessful();
        $this->assertSame([['homework.due_parent', 'Homework due tomorrow: Mathematics', 'Page 12, sums 1-10 — due '.$this->day('2026-10-21').'.']],
            $due($this->parents['amina']));
        $this->assertSame('homework.due_student', $due($this->aminaHerself)[0][0] ?? null);

        $this->travelTo(CarbonImmutable::parse('2026-10-20 18:00:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 0')->assertSuccessful();
        $this->assertCount(1, $due($this->parents['amina']), 'Once only.');

        // The school moves the hour to 6 in the morning; the next day's homework is told then.
        $this->switchTo($this->teacher)->fromApp();
        $this->putJson('/api/v1/homework/settings', ['reminder_hour' => 6])->assertForbidden();
        $this->switchTo($this->principal)->fromApp();
        $this->putJson('/api/v1/homework/settings', ['reminder_hour' => 24])->assertUnprocessable();
        $this->putJson('/api/v1/homework/settings', ['reminder_hour' => 6])->assertOk()->assertJsonPath('reminder_hour', 6);
        $this->travelTo(CarbonImmutable::parse('2026-10-21 05:59:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 0')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-10-21 06:00:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 3')->assertSuccessful();

        // Switched off: no reminders.
        $this->switchTo($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-23'])->assertCreated();
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'homework', false);
        $this->travelTo(CarbonImmutable::parse('2026-10-22 07:00:00', 'Africa/Nairobi'));
        $this->artisan('homework:send-reminders')->expectsOutput('People told: 0')->assertSuccessful();
    }

    public function test_the_file_is_private_to_the_class(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'hw').'.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->actingAs($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths, ['file' => new UploadedFile($path, 'sums.pdf', 'application/pdf', null, true)])->assertCreated();
        $id = $this->getJson('/api/v1/homework')->assertJsonPath('data.0.has_file', true)->assertJsonPath('data.0.file_name', 'sums.pdf')->json('data.0.id');

        $this->switchTo($this->parents['brian'])->fromApp();
        $this->get("/api/v1/homework/$id/file")->assertOk()->assertDownload('sums.pdf');
        $this->switchTo($this->aminaHerself)->fromApp();
        $this->get("/api/v1/homework/$id/file")->assertOk();
        $this->switchTo($this->parents['chebet'])->fromApp();
        $this->get("/api/v1/homework/$id/file")->assertNotFound();
        $this->switchTo($this->french)->fromApp();
        $this->get("/api/v1/homework/$id/file")->assertNotFound();

        // Another school cannot reach it.
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::PRINCIPAL))->fromApp();
        $this->get("/api/v1/homework/$id/file")->assertNotFound();

        $this->switchTo($this->principal)->fromApp();
        $this->give([$this->a], $this->maths, ['file' => UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')])->assertUnprocessable();
    }

    public function test_who_may_delete(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths)->assertCreated();
        $id = $this->getJson('/api/v1/homework')->json('data.0.id');

        $this->switchTo($this->french)->fromApp();
        $this->deleteJson("/api/v1/homework/$id")->assertForbidden();
        $this->switchTo($this->teacher)->fromApp();
        $this->deleteJson("/api/v1/homework/$id")->assertOk();
        $this->assertSame([], $this->getJson('/api/v1/homework')->json('data'));
        $this->assertTrue($this->inSchool($this->school, fn (): bool => Homework::withTrashed()->where('ulid', $id)->first()?->trashed() ?? false), 'In the recycle bin.');

        // The principal may delete what others posted; a parent sees nothing once it is gone.
        $this->give([$this->a], $this->maths)->assertCreated();
        $other = $this->getJson('/api/v1/homework')->json('data.0.id');
        $this->switchTo($this->principal)->fromApp();
        $this->assertTrue($this->getJson('/api/v1/homework')->json('data.0.can_delete'));
        $this->deleteJson("/api/v1/homework/$other")->assertOk();
        $this->switchTo($this->parents['amina'])->fromApp();
        $this->getJson('/api/v1/homework/portal/'.$this->students['amina']->ulid)->assertJsonPath('data', []);
    }

    public function test_the_portal_shows_homework_due_soon(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->give([$this->a], $this->maths, ['due_on' => '2026-10-22', 'title' => 'Sums'])->assertCreated();
        $this->give([$this->a], null, ['due_on' => '2026-11-20', 'title' => 'Project'])->assertCreated();

        $this->switchTo($this->parents['amina'])->fromApp();
        $card = collect($this->getJson('/api/v1/portal/children/'.$this->students['amina']->ulid)->assertOk()->json('cards'))->firstWhere('key', 'homework.child');
        $this->assertSame([['label' => 'homework.portal.due', 'value' => $this->day('2026-10-22').' · Mathematics: Sums']], $card['lines'] ?? null, 'Only the next 7 days.');
        $this->assertSame('/portal/homework/'.$this->students['amina']->ulid, $card['link'] ?? null);
        $this->assertSame(['Sums', 'Project'], array_column($this->getJson('/api/v1/homework/portal/'.$this->students['amina']->ulid)->json('data'), 'title'));
        $this->getJson('/api/v1/homework/portal/'.$this->students['chebet']->ulid)->assertNotFound();

        // The student sees it on their own page; another child's homework is not theirs.
        $this->switchTo($this->aminaHerself)->fromApp();
        $this->assertContains('homework.child', array_column($this->getJson('/api/v1/portal/me')->assertOk()->json('cards'), 'key'));
        $this->getJson('/api/v1/homework/portal/'.$this->students['amina']->ulid)->assertOk();
        $this->getJson('/api/v1/homework/portal/'.$this->students['brian']->ulid)->assertNotFound();

        // Nothing due: the card says so.
        $this->switchTo($this->parents['chebet'])->fromApp();
        $empty = collect($this->getJson('/api/v1/portal/children/'.$this->students['chebet']->ulid)->json('cards'))->firstWhere('key', 'homework.child');
        $this->assertSame([['label' => 'homework.portal.due', 'value_key' => 'homework.portal.none', 'tone' => 'muted']], $empty['lines'] ?? null);
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'homework', false);
        $this->actingAs($this->principal)->fromApp();
        $this->give([$this->a], $this->maths)->assertForbidden();
        $this->getJson('/api/v1/homework')->assertForbidden();
        $this->switchTo($this->parents['amina'])->fromApp();
        $this->getJson('/api/v1/homework/portal/'.$this->students['amina']->ulid)->assertForbidden();
        $this->assertNotContains('homework.child', array_column($this->getJson('/api/v1/portal/children/'.$this->students['amina']->ulid)->json('cards'), 'key'));
    }
}
