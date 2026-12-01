<?php

declare(strict_types=1);

namespace Modules\Students\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Family;
use Modules\Students\Models\Guardian;
use Tests\TestCase;

final class StudentsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private string $year;

    /** @var array<string, string> class name => first section id */
    private array $sections = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['code' => 'HS']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->json('id');
        foreach (['Grade 1', 'Grade 2'] as $name) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => 'primary'])->json();
            $this->sections[$name] = (string) $class['sections'][0]['id'];
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function add(string $first, string $last, array $extra = []): array
    {
        return $this->postJson('/api/v1/students', $extra + [
            'first_name' => $first, 'last_name' => $last, 'gender' => 'female',
            'date_of_birth' => '2019-03-02', 'admitted_on' => '2026-09-01',
        ])->assertCreated()->json();
    }

    public function test_student_numbers_follow_the_school_format_and_restart_each_year(): void
    {
        $this->assertSame('HS-2026-0001', $this->add('Amina', 'Yusuf')['student_no']);
        $second = $this->add('Juma', 'Otieno');
        $this->assertSame('HS-2026-0002', $second['student_no']);
        $this->assertSame('HS-2027-0001', $this->add('Late', 'Comer', ['admitted_on' => '2027-01-10'])['student_no']);

        // A number in the recycle bin is never given out again.
        $this->deleteJson('/api/v1/students/'.$second['id'])->assertOk();
        $this->assertSame('HS-2026-0003', $this->add('New', 'One')['student_no']);

        // A typed number cannot be chosen in "auto" mode.
        $this->assertSame('HS-2026-0004', $this->add('Typed', 'Number', ['student_no' => 'X-1'])['student_no']);
    }

    public function test_ethiopian_schools_number_by_the_ec_year(): void
    {
        $this->school->forceFill(['calendar' => 'ethiopian'])->save();
        // 11 Sep 2026 = 1 Meskerem 2019 E.C.; 10 Sep 2026 is still 2018 E.C.
        $this->assertSame('HS-2019-0001', $this->add('A', 'B', ['admitted_on' => '2026-09-11'])['student_no']);
        $this->assertSame('HS-2018-0001', $this->add('C', 'D', ['admitted_on' => '2026-09-10'])['student_no']);
    }

    public function test_manual_numbers_are_required_and_unique(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['students.id_mode' => 'manual']));

        $this->postJson('/api/v1/students', ['first_name' => 'A', 'last_name' => 'B', 'admitted_on' => '2026-09-01'])
            ->assertStatus(422)->assertJsonValidationErrors('student_no');
        $this->add('A', 'B', ['student_no' => 'ADM/001']);
        $this->postJson('/api/v1/students', ['first_name' => 'C', 'last_name' => 'D', 'admitted_on' => '2026-09-01', 'student_no' => 'ADM/001'])
            ->assertStatus(422)->assertJsonValidationErrors('student_no');

        // An edit may leave the number out, but may never empty it.
        $id = $this->add('E', 'F', ['student_no' => 'ADM/002'])['id'];
        $this->putJson("/api/v1/students/$id", ['first_name' => 'E', 'last_name' => 'G'])->assertOk()->assertJsonPath('student_no', 'ADM/002');
        $this->putJson("/api/v1/students/$id", ['first_name' => 'E', 'last_name' => 'G', 'student_no' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('student_no');
        $this->putJson("/api/v1/students/$id", ['first_name' => 'E', 'last_name' => 'G', 'student_no' => 'ADM/003'])->assertOk()->assertJsonPath('student_no', 'ADM/003');
    }

    public function test_a_possible_duplicate_needs_a_second_yes(): void
    {
        $this->add('Amina', 'Yusuf');
        $this->postJson('/api/v1/students', ['first_name' => 'AMINA', 'last_name' => 'yusuf', 'date_of_birth' => '2019-03-02', 'admitted_on' => '2026-09-01'])
            ->assertStatus(409)->assertJsonPath('code', 'possible_duplicate')->assertJsonPath('matches.0.name', 'Amina Yusuf');
        // Same name, other birthday: not a duplicate.
        $this->add('Amina', 'Yusuf', ['date_of_birth' => '2018-01-01']);
        $this->add('Amina', 'Yusuf', ['allow_duplicate' => true]);
    }

    public function test_enrolment_moves_keep_history_and_follow_the_rules(): void
    {
        $s = $this->add('Amina', 'Yusuf', ['section' => $this->sections['Grade 1']]);
        $this->assertSame('Grade 1 A', $s['section']['name']);
        $this->assertSame('2026-09-01', $s['section']['since']);
        $url = "/api/v1/students/{$s['id']}/enrollments";

        // Same day = correction, no history row.
        $this->postJson($url, ['section' => $this->sections['Grade 2'], 'starts_on' => '2026-09-01'])->assertOk()->assertJsonCount(1, 'enrollments');
        // A real move later.
        $moved = $this->postJson($url, ['section' => $this->sections['Grade 1'], 'starts_on' => '2026-11-02'])->assertOk()->json();
        $this->assertSame('Grade 1 A', $moved['section']['name']);
        $this->assertSame(['2026-11-02', null], [$moved['enrollments'][0]['starts_on'], $moved['enrollments'][0]['ends_on']]);
        $this->assertSame(['Grade 2 A', '2026-11-01'], [$moved['enrollments'][1]['section'], $moved['enrollments'][1]['ends_on']]);

        $this->postJson($url, ['section' => $this->sections['Grade 2'], 'starts_on' => '2026-10-01'])->assertStatus(422);
        $this->postJson($url, ['section' => $this->sections['Grade 2'], 'starts_on' => '2027-08-15'])->assertStatus(422);
        $this->postJson($url, ['section' => $this->sections['Grade 2'], 'starts_on' => '2026-08-01'])->assertStatus(422);

        $actions = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('subject_id', $s['id'])->pluck('action')->all());
        $this->assertSame(['student.created', 'student.enrolled', 'student.enrollment_corrected', 'student.moved'], $actions);
    }

    public function test_a_full_section_takes_nobody_else(): void
    {
        $section = $this->sections['Grade 1'];
        $this->putJson("/api/v1/academic/sections/$section", ['name' => 'A', 'capacity' => 1])->assertOk();
        $this->add('One', 'A', ['section' => $section]);
        $this->postJson('/api/v1/students', ['first_name' => 'Two', 'last_name' => 'B', 'admitted_on' => '2026-09-01', 'section' => $section])
            ->assertStatus(422)->assertJsonValidationErrors('section');
        // Nothing half-saved: no student without the section, number not used up.
        $this->getJson('/api/v1/students?search=Two')->assertJsonCount(0, 'data');
        $this->assertSame('HS-2026-0002', $this->add('Three', 'C')['student_no']);
    }

    public function test_leaving_ends_the_enrolment_and_rejoining_works(): void
    {
        $s = $this->add('Amina', 'Yusuf', ['section' => $this->sections['Grade 1']]);

        $this->postJson("/api/v1/students/{$s['id']}/leave", ['left_on' => '2026-08-01', 'reason' => 'x'])->assertStatus(422);
        $left = $this->postJson("/api/v1/students/{$s['id']}/leave", ['left_on' => '2026-12-18', 'reason' => 'Moved to Mombasa'])
            ->assertOk()->assertJsonPath('status', 'left')->json();
        $this->assertNull($left['section']);
        $this->assertSame('2026-12-18', $left['enrollments'][0]['ends_on']);
        $this->postJson("/api/v1/students/{$s['id']}/leave", ['left_on' => '2026-12-18', 'reason' => 'x'])->assertStatus(409);
        $this->postJson("/api/v1/students/{$s['id']}/enrollments", ['section' => $this->sections['Grade 1'], 'starts_on' => '2027-01-04'])->assertStatus(422);

        $this->getJson('/api/v1/students')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/students?status=left')->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/students/{$s['id']}/rejoin")->assertOk()->assertJsonPath('status', 'active');
        $this->postJson("/api/v1/students/{$s['id']}/enrollments", ['section' => $this->sections['Grade 1'], 'starts_on' => '2027-01-04'])->assertOk();
    }

    public function test_electives_must_be_offered_to_the_class_and_drop_on_a_move(): void
    {
        $art = $this->postJson('/api/v1/academic/subjects', ['name' => 'Art', 'code' => 'ART'])->json('id');
        $maths = $this->postJson('/api/v1/academic/subjects', ['name' => 'Maths', 'code' => 'MATH'])->json('id');
        $grade1 = $this->getJson('/api/v1/academic/classes')->json('data.0.id');
        $this->putJson("/api/v1/academic/classes/$grade1/subjects", ['subjects' => [
            ['subject' => $art, 'is_elective' => true], ['subject' => $maths, 'is_elective' => false],
        ]])->assertOk();
        $s = $this->add('Amina', 'Yusuf');

        $this->putJson("/api/v1/students/{$s['id']}/subjects", ['subjects' => [$art]])->assertStatus(409);
        $this->postJson("/api/v1/students/{$s['id']}/enrollments", ['section' => $this->sections['Grade 1'], 'starts_on' => '2026-09-01'])->assertOk();
        $this->putJson("/api/v1/students/{$s['id']}/subjects", ['subjects' => [$maths]])->assertStatus(422);
        $this->putJson("/api/v1/students/{$s['id']}/subjects", ['subjects' => [$art]])->assertOk()
            ->assertJsonPath('electives.0.name', 'Art')->assertJsonPath('electives_offered.0.name', 'Art');

        $after = $this->postJson("/api/v1/students/{$s['id']}/enrollments", ['section' => $this->sections['Grade 2'], 'starts_on' => '2026-10-01'])->json();
        $this->assertSame([], $after['electives'], 'Grade 2 does not offer Art.');
    }

    public function test_contact_details_follow_field_permissions(): void
    {
        $s = $this->add('Amina', 'Yusuf', ['phone' => '+254700000001', 'address' => 'Nairobi', 'national_id' => 'B123']);
        $id = $s['id'];

        // A teacher who does not teach the student's class does not even find them (D64).
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->getJson("/api/v1/students/$id")->assertNotFound();

        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp()->getJson("/api/v1/students/$id")
            ->assertJsonPath('contact.phone', '+254700000001')->assertJsonPath('national_id', null);

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->getJson("/api/v1/students/$id")->assertJsonPath('national_id', 'B123');
        // Principals may see but not change contact details.
        $this->putJson("/api/v1/students/$id", ['first_name' => 'Amina', 'last_name' => 'Yusuf', 'phone' => '+254700000009'])->assertForbidden();
        $this->putJson("/api/v1/students/$id", ['first_name' => 'Aminah', 'last_name' => 'Yusuf'])->assertOk()->assertJsonPath('contact.phone', '+254700000001');

        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->switchTo($registrar)->fromApp()->putJson("/api/v1/students/$id", ['first_name' => 'Aminah', 'last_name' => 'Yusuf', 'address' => 'Mombasa'])
            ->assertOk()->assertJsonPath('contact.address', 'Mombasa');

        // The log never shows the address itself.
        $row = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('subject_id', $id)->where('action', 'student.updated')->orderByDesc('seq')->firstOrFail());
        $this->assertSame(['masked' => true], $row->changes['address']);
    }

    public function test_guardians_link_to_siblings_and_unlinked_guardians_are_removed(): void
    {
        $a = $this->add('Amina', 'Yusuf')['id'];
        $b = $this->add('Omar', 'Yusuf')['id'];

        $mum = $this->postJson("/api/v1/students/$a/guardians", ['first_name' => 'Fatuma', 'last_name' => 'Yusuf', 'phone' => '+254 700 111 222', 'relation' => 'mother', 'is_primary' => true])
            ->assertCreated()->assertJsonPath('contact.phone', '+254700111222')->json('id');

        // Same phone again: probably the same person.
        $this->postJson("/api/v1/students/$b/guardians", ['first_name' => 'F', 'last_name' => 'Y', 'phone' => '+254700111222', 'relation' => 'mother'])
            ->assertStatus(409)->assertJsonPath('matches.0.id', $mum);
        $this->postJson("/api/v1/students/$b/guardians", ['guardian' => $mum, 'relation' => 'mother', 'is_primary' => true])->assertCreated();
        $this->postJson("/api/v1/students/$b/guardians", ['guardian' => $mum, 'relation' => 'mother'])->assertStatus(422);

        $dad = $this->postJson("/api/v1/students/$a/guardians", ['first_name' => 'Ali', 'last_name' => 'Yusuf', 'relation' => 'father', 'is_primary' => true])->json();
        $guardians = $this->getJson("/api/v1/students/$a")->json('guardians');
        $this->assertSame(['Ali Yusuf', true], [$guardians[0]['name'], $guardians[0]['is_primary']]);
        $this->assertFalse($guardians[1]['is_primary'], 'Only one primary guardian.');

        $this->getJson('/api/v1/guardians?search=Fatu')->assertJsonPath('data.0.students', 2);

        $this->deleteJson("/api/v1/student-guardians/{$dad['link']}")->assertOk();
        $this->assertFalse($this->inSchool($this->school, fn () => Guardian::query()->where('ulid', $dad['id'])->exists()));

        $foreign = $this->inSchool($this->makeSchool(), fn () => Guardian::factory()->create())->ulid;
        $this->postJson("/api/v1/students/$a/guardians", ['guardian' => $foreign, 'relation' => 'other'])->assertStatus(422);
    }

    public function test_families_group_siblings_and_empty_families_go_away(): void
    {
        $a = $this->add('Amina', 'Yusuf')['id'];
        $b = $this->add('Omar', 'Yusuf')['id'];

        $family = $this->putJson("/api/v1/students/$a/family", ['new_family' => 'Yusuf family'])->assertOk()->json('family.id');
        $this->putJson("/api/v1/students/$b/family", ['family' => $family])->assertOk()->assertJsonPath('family.siblings.0.name', 'Amina Yusuf');

        // Found by the family name or by a member's name; LIKE signs are plain text.
        $this->getJson('/api/v1/families?search=Yusuf')->assertOk()->assertJsonPath('data.0.id', $family)->assertJsonPath('data.0.members', ['Amina Yusuf', 'Omar Yusuf']);
        $this->getJson('/api/v1/families?search=Omar')->assertOk()->assertJsonPath('data.0.id', $family);
        $this->getJson('/api/v1/families?search=%25%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/families?search=Y')->assertUnprocessable();

        $this->putJson("/api/v1/students/$a/family", ['family' => null])->assertOk()->assertJsonPath('family', null);
        $this->putJson("/api/v1/students/$b/family", ['family' => null])->assertOk();
        $this->assertFalse($this->inSchool($this->school, fn () => Family::query()->where('ulid', $family)->exists()));
    }

    public function test_the_list_filters_by_search_class_and_section(): void
    {
        $this->add('Amina', 'Yusuf', ['section' => $this->sections['Grade 1']]);
        $this->add('Juma', 'Otieno', ['section' => $this->sections['Grade 2']]);
        $this->add('Zara', 'Ali');

        $this->assertSame(['Zara Ali', 'Juma Otieno', 'Amina Yusuf'], array_column($this->getJson('/api/v1/students')->json('data'), 'name'));
        $this->assertSame(['Juma Otieno'], array_column($this->getJson('/api/v1/students?search=otie')->json('data'), 'name'));
        $this->assertSame(['Amina Yusuf'], array_column($this->getJson('/api/v1/students?search=HS-2026-0001')->json('data'), 'name'));
        $this->assertSame(['Juma Otieno'], array_column($this->getJson('/api/v1/students?section='.$this->sections['Grade 2'])->json('data'), 'name'));
        $grade1 = $this->getJson('/api/v1/academic/classes')->json('data.0.id');
        $this->getJson("/api/v1/students?class=$grade1")->assertJsonPath('data.0.section.name', 'Grade 1 A')->assertJsonCount(1, 'data');

        // Ctrl+K finds students for people who may see them.
        $this->assertContains('Juma Otieno', array_column(collect($this->getJson('/api/v1/search?q=jum')->json('data'))->firstWhere('group', 'students')['items'] ?? [], 'title'));
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->assertNull(collect($this->switchTo($parent)->fromApp()->getJson('/api/v1/search?q=jum')->json('data'))->firstWhere('group', 'students'));
        $this->getJson('/api/v1/students')->assertForbidden();
    }

    public function test_searches_find_full_names_in_any_order(): void
    {
        $amina = $this->add('Amina', 'Yusuf', ['middle_name' => 'Hodan', 'section' => $this->sections['Grade 1']]);
        $this->add('Amina', 'Otieno');
        $this->add('Juma', 'Yusuf');
        $this->postJson("/api/v1/students/{$amina['id']}/guardians", ['first_name' => 'Fatuma', 'last_name' => 'Yusuf', 'relation' => 'mother', 'is_primary' => true])->assertCreated();
        $this->putJson("/api/v1/students/{$amina['id']}/family", ['new_family' => 'The Yusufs'])->assertOk();

        $names = fn (string $q): array => array_column($this->getJson('/api/v1/students?search='.urlencode($q))->json('data'), 'name');
        $this->assertSame(['Amina Hodan Yusuf'], $names('Amina Yusuf'));
        $this->assertSame(['Amina Hodan Yusuf'], $names('yusuf amina'));
        $this->assertSame(['Amina Hodan Yusuf'], $names('  Amina   Hod  '));
        $this->assertSame([], $names('Amina Ali'));
        $this->assertSame(['Amina Otieno', 'Amina Hodan Yusuf'], $names('Amina'));
        $this->assertSame(['Amina Hodan Yusuf'], $names('HS-2026-0001'));
        $this->assertSame([], $names('Amina %'));

        $this->assertSame(['Amina Hodan Yusuf'], array_column(collect($this->getJson('/api/v1/search?q='.urlencode('amina yus'))->json('data'))->firstWhere('group', 'students')['items'] ?? [], 'title'));
        $this->getJson('/api/v1/guardians?search='.urlencode('Fatuma Yusuf'))->assertJsonPath('data.0.name', 'Fatuma Yusuf')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/families?search='.urlencode('Amina Yusuf'))->assertJsonCount(1, 'data');
    }

    public function test_deleted_students_wait_in_the_recycle_bin(): void
    {
        $s = $this->add('Amina', 'Yusuf', ['section' => $this->sections['Grade 1']]);
        $this->deleteJson("/api/v1/students/{$s['id']}")->assertOk();

        $this->getJson("/api/v1/students/{$s['id']}")->assertNotFound();
        $this->getJson('/api/v1/recycle-bin/student')->assertJsonPath('data.0.label', 'Amina Yusuf (HS-2026-0001)');
        $this->postJson("/api/v1/recycle-bin/student/{$s['id']}/restore")->assertOk();
        $this->getJson("/api/v1/students/{$s['id']}")->assertOk()->assertJsonPath('section.name', 'Grade 1 A');
        $this->assertSame(1, $this->inSchool($this->school, fn () => Enrollment::query()->count()));
    }

    public function test_form_options_tell_the_form_what_it_may_show(): void
    {
        $this->getJson('/api/v1/students/form-options')->assertOk()
            ->assertJsonPath('id_mode', 'auto')
            ->assertJsonPath('current_year.name', '2026/2027')
            ->assertJsonPath('sections.0.name', 'Grade 1 A')
            ->assertJsonPath('can.edit_contact', true);

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->getJson('/api/v1/students/form-options')
            ->assertJsonPath('can.edit_contact', false)->assertJsonPath('can.edit_identity', false);
    }

    public function test_the_plan_limits_active_students(): void
    {
        $plan = Plan::factory()->create(['key' => 'tiny', 'max_students' => 2]);
        $this->school->forceFill(['plan_id' => $plan->id])->save();

        $a = $this->add('Amina', 'Yusuf')['id'];
        $this->add('Omar', 'Yusuf');
        $this->postJson('/api/v1/students', ['first_name' => 'Liya', 'last_name' => 'Bekele', 'admitted_on' => '2026-09-01'])->assertStatus(402);

        // Left students do not count, so a new one fits; rejoining then passes the limit.
        $this->postJson("/api/v1/students/$a/leave", ['left_on' => '2026-10-01', 'reason' => 'Moved away'])->assertOk();
        $c = $this->add('Liya', 'Bekele')['id'];
        $this->postJson("/api/v1/students/$a/rejoin")->assertStatus(402);
        $this->assertSame('left', $this->getJson("/api/v1/students/$a")->json('status'));

        // A deleted active student may only come back when there is room.
        $this->deleteJson("/api/v1/students/$c")->assertOk();
        $this->add('Daniel', 'Otieno');
        $this->postJson("/api/v1/recycle-bin/student/$c/restore")->assertStatus(402);

        $plan->forceFill(['max_students' => null])->save();
        $this->postJson("/api/v1/recycle-bin/student/$c/restore")->assertOk();
        $this->postJson("/api/v1/students/$a/rejoin")->assertOk();
    }
}
