<?php

declare(strict_types=1);

namespace Modules\Portal\Tests;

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
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** Parent requests: an absence or a letter; the office answers (D134, D136). */
final class RequestsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $mother;

    private User $father;

    private User $registrar;

    private User $teacher;

    /** @var array<string, Student> */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR, User::factory()->create(['name' => 'Rita Registrar']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->mother = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Mary Otieno']));
        $this->father = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Joe Kamau']));

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $section = Section::factory()->create(['class_id' => SchoolClass::factory()->create()->id]);

            foreach (['Amina' => $this->mother, 'Brian' => $this->father] as $name => $parent) {
                $student = Student::factory()->create(['first_name' => $name, 'last_name' => 'Otieno']);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id, 'guardian_id' => Guardian::factory()->create(['user_id' => $parent->id])->id]);
                $this->children[$name] = $student;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ask(array $data): TestResponse
    {
        return $this->postJson('/api/v1/portal/requests', $data + ['student' => $this->children['Amina']->ulid, 'reason' => 'Doctor visit']);
    }

    /**
     * @return list<string>
     */
    private function told(User $user): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): string => "$n->type | $n->body")->all());
    }

    public function test_an_absence_is_asked_and_answered_without_touching_attendance(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $id = $this->ask(['kind' => 'absence', 'from' => '2026-10-22', 'to' => '2026-10-23'])->assertCreated()
            ->assertJsonPath('status', 'waiting')->assertJsonPath('from', '2026-10-22')->json('id');
        $this->assertSame(['portal.request_new | Mary Otieno asks for an absence for Amina Otieno.'], $this->told($this->registrar));
        $this->assertSame([], $this->told($this->teacher));

        // Rules for days.
        $this->ask(['kind' => 'absence'])->assertJsonValidationErrors('from');
        $this->ask(['kind' => 'absence', 'from' => '2026-10-23', 'to' => '2026-10-22'])->assertJsonValidationErrors('to');
        $this->ask(['kind' => 'absence', 'from' => '2026-10-05'])->assertJsonValidationErrors('from');
        $this->ask(['kind' => 'absence', 'from' => '2026-10-22', 'to' => '2026-11-21'])->assertJsonValidationErrors('to');
        $this->ask(['kind' => 'absence', 'from' => '2026-10-22', 'to' => '2026-11-20'])->assertCreated();
        // Not their child.
        $this->ask(['kind' => 'absence', 'from' => '2026-10-22', 'student' => $this->children['Brian']->ulid])->assertJsonValidationErrors('student');

        // Only the office answers.
        $this->switchTo($this->teacher)->fromApp();
        $this->getJson('/api/v1/portal/requests')->assertForbidden();
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => true])->assertForbidden();

        $this->switchTo($this->registrar)->fromApp();
        $this->assertCount(2, $this->getJson('/api/v1/portal/requests')->assertOk()->json('data'));
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => true, 'note' => ' Get well soon. '])->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('note', 'Get well soon.');
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => false])->assertJsonPath('errors.request.0', 'This request was already answered.');
        $this->assertCount(1, $this->getJson('/api/v1/portal/requests')->json('data'), 'Waiting ones only.');
        $this->assertCount(2, $this->getJson('/api/v1/portal/requests?status=all')->json('data'));

        // Attendance is not changed by itself (D134); the parent hears.
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => AttendanceRecord::query()->count()));
        $this->assertSame(['portal.request_decided | Your request for Amina Otieno was approved.'], $this->told($this->mother));
        $this->switchTo($this->mother)->fromApp();
        $this->assertSame(['approved', 'waiting'], array_column(array_reverse($this->getJson('/api/v1/portal/requests/mine')->json('data')), 'status'));
        $this->switchTo($this->father)->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/portal/requests/mine')->json('data'));
    }

    public function test_a_letter_is_issued_and_downloaded_by_the_parent(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $letters = $this->getJson('/api/v1/portal/requests/options')->assertOk()->json('letters');
        $this->assertNotEmpty($letters);
        $this->ask(['kind' => 'letter'])->assertJsonValidationErrors('template');
        $id = $this->ask(['kind' => 'letter', 'template' => $letters[0]['id'], 'reason' => 'For the embassy'])->assertCreated()
            ->assertJsonPath('letter', $letters[0]['name'])->json('id');
        $this->get("/api/v1/portal/requests/$id/letter")->assertNotFound();

        $this->switchTo($this->registrar)->fromApp();
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => true])->assertOk()->assertJsonPath('has_letter', true);
        $this->assertSame(1, $this->inSchool($this->school, fn (): int => CertificateIssue::query()->where('student_id', $this->children['Amina']->id)->count()));

        $this->switchTo($this->mother)->fromApp();
        $this->get("/api/v1/portal/requests/$id/letter")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->switchTo($this->father)->fromApp();
        $this->get("/api/v1/portal/requests/$id/letter")->assertNotFound();

        // Taken back by the school: no more download.
        $this->inSchool($this->school, fn () => CertificateIssue::query()->update(['revoked_at' => now(), 'revoked_reason' => 'Mistake']));
        $this->switchTo($this->mother)->fromApp();
        $this->get("/api/v1/portal/requests/$id/letter")->assertNotFound();
    }

    public function test_letters_need_the_certificates_module_and_the_right_to_issue(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $letter = $this->getJson('/api/v1/portal/requests/options')->json('letters.0.id');
        $id = $this->ask(['kind' => 'letter', 'template' => $letter])->assertCreated()->json('id');

        app(Features::class)->set(SwitchScope::School, $this->school->id, 'certificates', false);
        $this->assertSame([], $this->getJson('/api/v1/portal/requests/options')->json('letters'));
        $this->ask(['kind' => 'letter', 'template' => $letter])->assertJsonValidationErrors('template');
        $this->switchTo($this->registrar)->fromApp();
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => true])->assertForbidden();
        // Refusing is still possible.
        $this->postJson("/api/v1/portal/requests/$id/decide", ['approve' => false, 'note' => 'Ask at the office'])->assertOk()->assertJsonPath('status', 'refused');
    }
}
