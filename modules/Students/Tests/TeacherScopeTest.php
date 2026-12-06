<?php

declare(strict_types=1);

namespace Modules\Students\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D64: teachers see only the students of their sections (class teacher or teaching it).
 */
final class TeacherScopeTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    /** @var array<string, string> section label => section id */
    private array $sections = [];

    /** @var array<string, string> class name => class id */
    private array $classes = [];

    private string $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['code' => 'HS']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $this->maths = (string) $this->postJson('/api/v1/academic/subjects', ['name' => 'Mathematics', 'code' => 'MATH'])->assertCreated()->json('id');

        foreach (['Grade 1', 'Grade 2'] as $name) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => 'primary'])->assertCreated()->json();
            $this->classes[$name] = (string) $class['id'];
            $this->sections[$name.' A'] = (string) $class['sections'][0]['id'];
        }

        $this->putJson('/api/v1/academic/classes/'.$this->classes['Grade 2'].'/subjects', ['subjects' => [['subject' => $this->maths, 'is_elective' => false]]])->assertOk();
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    private function add(string $first, string $section, array $extra = []): string
    {
        return (string) $this->switchTo($this->owner)->fromApp()->postJson('/api/v1/students', $extra + [
            'first_name' => $first, 'last_name' => 'Test', 'admitted_on' => '2026-09-01', 'section' => $this->sections[$section],
        ])->assertCreated()->json('id');
    }

    /**
     * @return list<string>
     */
    private function listed(User $user): array
    {
        $names = array_column($this->switchTo($user)->fromApp()->getJson('/api/v1/students')->assertOk()->json('data'), 'name');
        sort($names);

        return $names;
    }

    public function test_teachers_see_only_their_own_sections(): void
    {
        $amina = $this->add('Amina', 'Grade 1 A');
        $omar = $this->add('Omar', 'Grade 2 A');
        $this->add('Liya', 'Grade 2 A');

        $classTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $mathsTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $newTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);

        $this->putJson('/api/v1/academic/sections/'.$this->sections['Grade 1 A'], ['name' => 'A', 'class_teacher' => $this->membership($classTeacher)])->assertOk();
        $this->putJson('/api/v1/academic/teachers/'.$this->membership($mathsTeacher).'/assignments', ['assignments' => [
            ['section' => $this->sections['Grade 2 A'], 'subject' => $this->maths],
            ['section' => $this->sections['Grade 2 A'], 'subject' => $this->maths],
        ]])->assertOk()->assertJsonCount(1, 'assignments')->assertJsonPath('assignments.0.subject.name', 'Mathematics');

        $this->assertSame(['Amina Test'], $this->listed($classTeacher));
        $this->assertSame(['Liya Test', 'Omar Test'], $this->listed($mathsTeacher));
        $this->assertSame([], $this->listed($newTeacher));
        $this->assertSame(['Amina Test', 'Liya Test', 'Omar Test'], $this->listed($principal));

        // Outside the scope: "not found", everywhere.
        $this->switchTo($classTeacher)->fromApp()->getJson("/api/v1/students/$omar")->assertNotFound();
        $this->get("/api/v1/students/$omar/photo")->assertNotFound();
        $this->getJson("/api/v1/students/$amina")->assertOk();
        $found = collect($this->getJson('/api/v1/search?q=omar')->json('data'))->firstWhere('group', 'students');
        $this->assertSame([], $found['items'] ?? []);
        $this->assertSame(['Amina Test'], array_column(collect($this->getJson('/api/v1/search?q=Test')->json('data'))->firstWhere('group', 'students')['items'] ?? [], 'title'));

        // A move takes the student out of one scope and into the other.
        $this->switchTo($principal)->fromApp()->postJson("/api/v1/students/$amina/enrollments", ['section' => $this->sections['Grade 2 A'], 'starts_on' => '2026-10-01'])->assertOk();
        $this->assertSame([], $this->listed($classTeacher));
        $this->assertSame(['Amina Test', 'Liya Test', 'Omar Test'], $this->listed($mathsTeacher));

        // Leaving ends the place, so the teacher no longer sees them.
        $this->switchTo($principal)->fromApp()->postJson("/api/v1/students/$omar/leave", ['left_on' => '2026-11-01', 'reason' => 'Moved'])->assertOk();
        $this->assertSame(['Amina Test', 'Liya Test'], array_values(array_diff($this->listed($mathsTeacher), [])));
    }

    public function test_guardian_and_family_searches_stay_inside_the_scope(): void
    {
        $amina = $this->add('Amina', 'Grade 1 A');
        $omar = $this->add('Omar', 'Grade 2 A');
        $this->postJson("/api/v1/students/$amina/guardians", ['first_name' => 'Fatuma', 'last_name' => 'Ali', 'relation' => 'mother'])->assertCreated();
        $this->postJson("/api/v1/students/$omar/guardians", ['first_name' => 'Fikru', 'last_name' => 'Alemu', 'relation' => 'father'])->assertCreated();
        $this->putJson("/api/v1/students/$amina/family", ['new_family' => 'Ali family'])->assertOk();
        $this->putJson("/api/v1/students/$omar/family", ['new_family' => 'Alemu family'])->assertOk();

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->putJson('/api/v1/academic/sections/'.$this->sections['Grade 1 A'], ['name' => 'A', 'class_teacher' => $this->membership($teacher)])->assertOk();

        $this->switchTo($teacher)->fromApp();
        $this->assertSame(['Fatuma Ali'], array_column($this->getJson('/api/v1/guardians?search=Al')->json('data'), 'name'));
        $this->assertSame(['Ali family'], array_column($this->getJson('/api/v1/families?search=Al')->json('data'), 'name'));
    }

    public function test_class_teachers_see_the_medical_alert_of_their_own_class_only(): void
    {
        $amina = $this->add('Amina', 'Grade 1 A');
        $omar = $this->add('Omar', 'Grade 2 A');
        foreach ([$amina, $omar] as $id) {
            $this->putJson("/api/v1/students/$id/medical", ['blood_group' => 'O+', 'allergies' => 'Peanuts', 'medications' => 'EpiPen'])->assertOk();
        }

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->putJson('/api/v1/academic/sections/'.$this->sections['Grade 1 A'], ['name' => 'A', 'class_teacher' => $this->membership($teacher)])->assertOk();
        $this->putJson('/api/v1/academic/teachers/'.$this->membership($teacher).'/assignments', ['assignments' => [['section' => $this->sections['Grade 2 A']]]])->assertOk();

        $this->switchTo($teacher)->fromApp();
        // Own class: allergies and conditions only.
        $this->getJson("/api/v1/students/$amina")->assertOk()
            ->assertJsonPath('medical.allergies', 'Peanuts')->assertJsonPath('medical.blood_group', null)->assertJsonPath('medical.medications', null)
            ->assertJsonPath('can.medical_alert_only', true)->assertJsonPath('can.edit_medical', false);
        // A class they only teach: nothing.
        $this->getJson("/api/v1/students/$omar")->assertOk()->assertJsonPath('medical', null);
        $this->putJson("/api/v1/students/$amina/medical", ['allergies' => 'none'])->assertForbidden();

        $rows = collect($this->getJson('/api/v1/students')->json('data'))->keyBy('id');
        $this->assertTrue($rows[$amina]['medical_alert']);
        $this->assertFalse($rows[$omar]['medical_alert']);
    }

    public function test_teaching_assignments_are_checked_and_logged(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $url = '/api/v1/academic/teachers/'.$this->membership($teacher).'/assignments';

        // Grade 1 does not have Mathematics.
        $this->putJson($url, ['assignments' => [['section' => $this->sections['Grade 1 A'], 'subject' => $this->maths]]])
            ->assertStatus(422)->assertJsonValidationErrors('assignments.0.subject');
        $this->putJson($url, ['assignments' => [['section' => 'nope']]])->assertStatus(422);
        $this->putJson('/api/v1/academic/teachers/'.$this->membership($parent).'/assignments', ['assignments' => []])->assertNotFound();

        $this->putJson($url, ['assignments' => [['section' => $this->sections['Grade 1 A']]]])->assertOk();
        $this->putJson($url, ['assignments' => [['section' => $this->sections['Grade 1 A']]]])->assertOk();
        $this->assertSame(1, $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'teacher.assignments_changed')->count()), 'No change, no new log row.');
        $this->getJson($url)->assertOk()->assertJsonPath('assignments.0.section.name', 'Grade 1 A')->assertJsonPath('class_teacher_of', []);

        // Teachers may not change assignments.
        $this->switchTo($teacher)->fromApp()->putJson($url, ['assignments' => []])->assertForbidden();
    }
}
