<?php

declare(strict_types=1);

namespace Modules\Notices\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeRecipient;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** School notices: targets, teacher limits, read receipts, sending again, groups, files (Phase 6 step 3). */
final class NoticesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    private User $teacher;

    private User $accountant;

    /** @var array<string, User> */
    private array $parents = [];

    /** @var array<string, Student> */
    private array $students = [];

    private Section $a;

    private Section $b;

    private SchoolClass $grade1;

    private User $aminaHerself;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['name' => 'Olga Owner']));
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL, User::factory()->create(['name' => 'Grace Principal']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT, User::factory()->create(['name' => 'Ann Accountant']));
        $this->aminaHerself = $this->withRole($this->school, DefaultRoles::STUDENT, User::factory()->create(['name' => 'Amina Otieno']));

        foreach (['amina' => 'Mary Otieno', 'brian' => 'Joe Kamau', 'chebet' => 'Ruth Chebet', 'dawit' => 'Abel Dawit'] as $key => $name) {
            $this->parents[$key] = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => $name]));
        }

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['name' => '2026/2027', 'is_current' => true]);
            $this->grade1 = SchoolClass::factory()->create(['name' => 'Grade 1']);
            $this->a = Section::factory()->create(['class_id' => $this->grade1->id, 'name' => 'A',
                'class_teacher_id' => Membership::query()->where('user_id', $this->teacher->id)->value('id')]);
            $this->b = Section::factory()->create(['class_id' => $this->grade1->id, 'name' => 'B']);

            foreach (['amina' => $this->a, 'brian' => $this->a, 'chebet' => $this->b, 'dawit' => $this->a] as $key => $section) {
                $student = Student::factory()->create(['first_name' => ucfirst($key), 'last_name' => 'Otieno', 'status' => $key === 'dawit' ? 'left' : 'active',
                    'user_id' => $key === 'amina' ? $this->aminaHerself->id : null]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id,
                    'ends_on' => $key === 'dawit' ? '2026-10-01' : null]);
                StudentGuardian::factory()->create(['student_id' => $student->id,
                    'guardian_id' => Guardian::factory()->create(['first_name' => explode(' ', $this->parents[$key]->name)[0],
                        'last_name' => explode(' ', $this->parents[$key]->name)[1], 'user_id' => $this->parents[$key]->id])->id]);
                $this->students[$key] = $student;
            }
        });
    }

    /**
     * @param  list<array{kind: string, id?: string|null}>  $targets
     * @param  array<string, mixed>  $extra
     */
    private function send(array $targets, array $extra = []): TestResponse
    {
        return $this->post('/api/v1/notices', $extra + ['title' => 'Sports day', 'body' => "Sports day is on Friday.\nCome at 8.",
            'to_parents' => '1', 'to_students' => '0', 'to_staff' => '0', 'targets' => $targets], ['Accept' => 'application/json']);
    }

    /**
     * @return array<string, string> user name => as
     */
    private function recipients(string $notice): array
    {
        return $this->inSchool($this->school, fn (): array => NoticeRecipient::query()
            ->where('notice_id', Notice::query()->where('ulid', $notice)->value('id'))->get()
            ->mapWithKeys(fn (NoticeRecipient $r): array => [(string) User::query()->whereKey($r->user_id)->value('name') => $r->as])->sortKeys()->all());
    }

    private function guardianOf(string $key): string
    {
        return $this->inSchool($this->school, fn (): string => (string) Guardian::query()->where('user_id', $this->parents[$key]->id)->value('ulid'));
    }

    public function test_the_office_sends_to_a_class_and_the_people_are_saved_and_told(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->send([['kind' => 'class', 'id' => $this->grade1->ulid]], ['to_students' => '1'])->assertCreated()->assertJsonPath('recipients', 4)->json('id');

        // Parents of the students in Grade 1 now (Dawit left), and Amina, who has her own account.
        $this->assertSame(['Amina Otieno' => 'student', 'Joe Kamau' => 'parent', 'Mary Otieno' => 'parent', 'Ruth Chebet' => 'parent'], $this->recipients($id));
        $told = $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $this->parents['amina']->id)->get()
            ->map(fn (UserNotification $n): array => [$n->type, $n->title, $n->body, $n->url])->all());
        $this->assertSame([['notices.parent', 'Sports day', 'Sports day is on Friday. Come at 8.', "/notices/$id"]], $told);
        $this->assertSame('notices.student', $this->inSchool($this->school, fn () => UserNotification::query()->where('user_id', $this->aminaHerself->id)->value('type')));
    }

    public function test_whole_school_and_staff(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->send([['kind' => 'school']], ['to_staff' => '1'])->assertCreated()->json('id');
        // Staff (not the sender) and parents of active students (Dawit left the school).
        $this->assertSame(['Ann Accountant' => 'staff', 'Joe Kamau' => 'parent', 'Mary Otieno' => 'parent', 'Olga Owner' => 'staff', 'Ruth Chebet' => 'parent',
            'Tom Teacher' => 'staff'], $this->recipients($id));

        // A suspended member gets nothing.
        $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $this->parents['brian']->id)->update(['status' => Membership::STATUS_SUSPENDED]));
        $later = $this->send([['kind' => 'school']])->assertCreated()->json('id');
        $this->assertArrayNotHasKey('Joe Kamau', $this->recipients($later));

        $staffOnly = $this->send([['kind' => 'staff']], ['to_parents' => '0'])->assertCreated()->json('id');
        $this->assertNotContains('parent', $this->recipients($staffOnly));
        $this->assertSame('staff', $this->recipients($staffOnly)['Tom Teacher']);
    }

    public function test_a_teacher_sends_only_to_the_sections_they_teach(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $options = $this->getJson('/api/v1/notices/options')->assertOk()->json();
        $this->assertFalse($options['all']);
        $this->assertSame([['id' => $this->grade1->ulid, 'name' => 'Grade 1', 'sections' => [['id' => $this->a->ulid, 'name' => 'A']]]], $options['classes']);
        $this->assertSame([], $options['groups']);

        $id = $this->send([['kind' => 'section', 'id' => $this->a->ulid]], ['to_staff' => '1'])->assertCreated()->json('id');
        $this->assertSame(['Joe Kamau' => 'parent', 'Mary Otieno' => 'parent'], $this->recipients($id), 'No staff from a teacher.');

        foreach ([[['kind' => 'section', 'id' => $this->b->ulid]], [['kind' => 'class', 'id' => $this->grade1->ulid]], [['kind' => 'school']],
            [['kind' => 'staff']], [['kind' => 'parent', 'id' => $this->guardianOf('chebet')]]] as $targets) {
            $this->send($targets)->assertUnprocessable()->assertJsonPath('errors.targets.0', 'You may only send notices to the classes you teach.');
        }

        // One parent of a child they teach.
        $one = $this->send([['kind' => 'parent', 'id' => $this->guardianOf('brian')]])->assertCreated()->json('id');
        $this->assertSame(['Joe Kamau' => 'parent'], $this->recipients($one));
        $this->assertSame(['Joe Kamau'], array_column($this->getJson('/api/v1/notices/parents?q=Kam')->assertOk()->json('data'), 'name'));
        $this->assertSame([], $this->getJson('/api/v1/notices/parents?q=Chebet')->assertOk()->json('data'));

        // Without the right: nothing.
        $this->actingAs($this->accountant)->fromApp();
        $this->send([['kind' => 'section', 'id' => $this->a->ulid]])->assertForbidden();
    }

    public function test_parents_read_it_and_the_sender_sees_who_read_and_sends_again_to_unread(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->send([['kind' => 'section', 'id' => $this->a->ulid]])->assertCreated()->json('id');

        $this->switchTo($this->parents['amina'])->fromApp();
        $this->getJson('/api/v1/notices')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.read', false)->assertJsonPath('data.0.from', 'Grace Principal');
        $this->getJson("/api/v1/notices/$id")->assertOk()->assertJsonPath('body', "Sports day is on Friday.\nCome at 8.")->assertJsonPath('manage', false)
            ->assertJsonPath('stats', null);
        $this->getJson('/api/v1/notices')->assertJsonPath('unread', 0)->assertJsonPath('data.0.read', true);
        $this->getJson("/api/v1/notices/$id/readers")->assertForbidden();
        $this->postJson("/api/v1/notices/$id/remind")->assertForbidden();

        // Not a recipient: not found.
        $this->switchTo($this->parents['chebet'])->fromApp();
        $this->getJson("/api/v1/notices/$id")->assertNotFound();

        $this->switchTo($this->principal)->fromApp();
        $this->getJson("/api/v1/notices/$id")->assertJsonPath('stats.recipients', 2)->assertJsonPath('stats.read', 1);
        $this->assertSame([['Joe Kamau', false], ['Mary Otieno', true]], array_map(fn (array $r): array => [$r['name'], $r['read_at'] !== null],
            $this->getJson("/api/v1/notices/$id/readers")->assertOk()->json('data')));
        $this->getJson('/api/v1/notices/sent')->assertOk()->assertJsonPath('data.0.read', 1)->assertJsonPath('data.0.recipients', 2)
            ->assertJsonPath('data.0.to', ['Grade 1 A']);

        $count = fn (User $u): int => $this->inSchool($this->school, fn (): int => UserNotification::query()->where('user_id', $u->id)->count());
        $this->postJson("/api/v1/notices/$id/remind")->assertOk()->assertJsonPath('sent', 1);
        $this->assertSame([2, 1], [$count($this->parents['brian']), $count($this->parents['amina'])]);
        $this->postJson("/api/v1/notices/$id/remind")->assertUnprocessable();
        $this->travel(61)->minutes();
        $this->postJson("/api/v1/notices/$id/remind")->assertOk();

        // The teacher of section A did not send it and cannot see who read it.
        $this->switchTo($this->teacher)->fromApp();
        $this->getJson("/api/v1/notices/$id/readers")->assertForbidden();
        $this->getJson('/api/v1/notices/sent')->assertOk()->assertJsonPath('data', []);
    }

    public function test_groups_reach_their_staff_and_the_parents_of_their_students(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $group = $this->postJson('/api/v1/notices/groups', ['name' => 'Football team'])->assertCreated()->json('id');
        $this->postJson('/api/v1/notices/groups', ['name' => 'Football team'])->assertUnprocessable();
        $accountant = $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $this->accountant->id)->value('ulid'));
        $found = $this->getJson('/api/v1/notices/groups/people?q=Ann')->assertOk()->json();
        $this->assertSame([['id' => $accountant, 'name' => 'Ann Accountant']], $found['staff']);
        $this->assertSame(['Chebet Otieno'], array_column($this->getJson('/api/v1/notices/groups/people?q=Chebet')->json('students'), 'name'));
        // Parents are not staff.
        $this->assertSame([], $this->getJson('/api/v1/notices/groups/people?q=Mary')->json('staff'));
        $parentMembership = $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $this->parents['amina']->id)->value('ulid'));
        $this->putJson("/api/v1/notices/groups/$group/members", ['students' => [$this->students['chebet']->ulid], 'staff' => [$parentMembership]])
            ->assertUnprocessable();
        $this->putJson("/api/v1/notices/groups/$group/members", ['students' => [$this->students['chebet']->ulid], 'staff' => [$accountant]])
            ->assertOk()->assertJsonPath('students.0.name', 'Chebet Otieno')->assertJsonPath('staff.0.name', 'Ann Accountant');

        $id = $this->send([['kind' => 'group', 'id' => $group]])->assertCreated()->json('id');
        $this->assertSame(['Ann Accountant' => 'staff', 'Ruth Chebet' => 'parent'], $this->recipients($id));

        // Renamed later: the sent notice keeps the old name.
        $this->putJson("/api/v1/notices/groups/$group", ['name' => 'Football'])->assertOk();
        $this->getJson("/api/v1/notices/$id")->assertJsonPath('to', ['Football team']);
        $this->deleteJson("/api/v1/notices/groups/$group")->assertOk();
        $this->send([['kind' => 'group', 'id' => $group]])->assertUnprocessable();

        $this->switchTo($this->teacher)->fromApp();
        $this->getJson('/api/v1/notices/groups')->assertForbidden();
    }

    public function test_a_private_file_only_for_its_people(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'nt').'.pdf';
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->actingAs($this->principal)->fromApp();
        $id = $this->send([['kind' => 'section', 'id' => $this->a->ulid]], ['file' => new UploadedFile($path, 'trip-form.pdf', 'application/pdf', null, true)])
            ->assertCreated()->json('id');
        $this->getJson("/api/v1/notices/$id")->assertJsonPath('has_file', true)->assertJsonPath('file_name', 'trip-form.pdf');

        $this->switchTo($this->parents['brian'])->fromApp();
        $this->get("/api/v1/notices/$id/file")->assertOk()->assertDownload('trip-form.pdf');
        $this->switchTo($this->parents['chebet'])->fromApp();
        $this->get("/api/v1/notices/$id/file")->assertNotFound();

        // Too big (over 5 MB).
        $this->switchTo($this->principal)->fromApp();
        $this->send([['kind' => 'school']], ['file' => UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')])->assertUnprocessable();
    }

    public function test_nobody_to_tell_and_bad_input(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $this->send([['kind' => 'section', 'id' => $this->b->ulid]], ['to_parents' => '0'])->assertUnprocessable()
            ->assertJsonPath('errors.targets.0', 'Nobody would get this notice. Choose other people.');
        $this->send([['kind' => 'section', 'id' => 'nope']])->assertUnprocessable();
        $this->send([])->assertUnprocessable();
        $this->send([['kind' => 'school']], ['title' => '   '])->assertUnprocessable();
        $this->send([['kind' => 'everyone']])->assertUnprocessable();
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => Notice::query()->count()));
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'notices', false);
        $this->actingAs($this->principal)->fromApp();
        $this->send([['kind' => 'school']])->assertForbidden();
        $this->getJson('/api/v1/notices')->assertForbidden();
    }

    public function test_the_parent_portal_shows_new_notices(): void
    {
        $this->actingAs($this->parents['amina'])->fromApp();
        $this->assertNotContains('notices.home', array_column($this->getJson('/api/v1/portal')->assertOk()->json('cards'), 'key'), 'No notices yet.');

        $this->switchTo($this->principal)->fromApp();
        $id = $this->send([['kind' => 'section', 'id' => $this->a->ulid]])->assertCreated()->json('id');
        $this->switchTo($this->parents['amina'])->fromApp();
        $card = fn (): ?array => collect($this->getJson('/api/v1/portal')->json('cards'))->firstWhere('key', 'notices.home');
        $this->assertSame([['label' => 'notices.portal.unread', 'value' => '1', 'tone' => 'bad'],
            ['label' => 'notices.portal.latest', 'value' => 'Sports day']], $card()['lines'] ?? null);
        $this->getJson("/api/v1/notices/$id")->assertOk();
        $this->assertSame(['label' => 'notices.portal.unread', 'value' => '0', 'tone' => 'good'], $card()['lines'][0] ?? null);
    }
}
