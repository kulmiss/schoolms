<?php

declare(strict_types=1);

namespace Modules\Behaviour\Tests;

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
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Behaviour\Models\BehaviourCategory;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** Behaviour: who writes, categories, telling parents, what families see (Phase 6 step 9, D145–D148). */
final class BehaviourTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $registrar;

    /** Class teacher of 7A. */
    private User $teacher;

    /** Teaches nothing. */
    private User $other;

    private User $amina;

    /** @var array<string, User> */
    private array $parents = [];

    /** @var array<string, Student> */
    private array $students = [];

    private Section $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->other = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->amina = $this->withRole($this->school, DefaultRoles::STUDENT);

        foreach (['amina', 'brian', 'chebet'] as $key) {
            $this->parents[$key] = $this->withRole($this->school, DefaultRoles::PARENT);
        }

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $class = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $this->a = Section::factory()->create(['class_id' => $class->id, 'name' => 'A',
                'class_teacher_id' => Membership::query()->where('user_id', $this->teacher->id)->value('id')]);
            $b = Section::factory()->create(['class_id' => $class->id, 'name' => 'B']);

            foreach (['amina' => $this->a, 'brian' => $this->a, 'chebet' => $b] as $key => $section) {
                $student = Student::factory()->create(['first_name' => ucfirst($key), 'last_name' => 'Otieno',
                    'user_id' => $key === 'amina' ? $this->amina->id : null]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id,
                    'guardian_id' => Guardian::factory()->create(['user_id' => $this->parents[$key]->id])->id]);
                $this->students[$key] = $student;
            }
        });
    }

    private function category(string $name): string
    {
        return (string) collect($this->getJson('/api/v1/behaviour/options')->assertOk()->json('categories'))->firstWhere('name', $name)['id'];
    }

    /**
     * @param  list<string>  $students  keys
     * @param  array<string, mixed>  $extra
     */
    private function write(array $students, string $category, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/behaviour', $extra + ['students' => array_map(fn (string $k): string => $this->students[$k]->ulid, $students),
            'category' => $this->category($category), 'happened_on' => '2026-10-20', 'details' => 'Helped a new pupil find the library.',
            'staff_note' => 'Follow up with the counsellor.', 'shared' => true, 'tell_parents' => true]);
    }

    /**
     * @return list<string>
     */
    private function told(User $user): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $user->id)->pluck('title')->all());
    }

    public function test_the_ready_list_is_made_once_and_the_school_keeps_it(): void
    {
        $this->actingAs($this->registrar)->fromApp();
        $this->assertCount(10, $this->getJson('/api/v1/behaviour/categories')->assertOk()->json('data'));
        $this->assertCount(10, $this->getJson('/api/v1/behaviour/options')->json('categories'));
        $this->assertSame(10, $this->inSchool($this->school, fn (): int => BehaviourCategory::query()->count()));

        $id = $this->postJson('/api/v1/behaviour/categories', ['kind' => 'merit', 'name' => ' Sports '])->assertCreated()->json('id');
        $this->postJson('/api/v1/behaviour/categories', ['kind' => 'merit', 'name' => 'kindness'])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'This name is already used.');
        // The same name is fine for the other kind.
        $this->postJson('/api/v1/behaviour/categories', ['kind' => 'incident', 'name' => 'Kindness'])->assertCreated();
        $this->putJson("/api/v1/behaviour/categories/$id", ['name' => 'Sports day', 'active' => false])->assertOk()->assertJsonPath('active', false);
        $this->assertNotContains('Sports day', array_column($this->getJson('/api/v1/behaviour/options')->json('categories'), 'name'));

        $this->switchTo($this->teacher)->fromApp();
        $this->getJson('/api/v1/behaviour/categories')->assertForbidden();
        $this->putJson('/api/v1/behaviour/settings', ['tell_parents' => true])->assertForbidden();
    }

    public function test_a_teacher_writes_for_students_they_teach(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->assertSame([['id' => $this->a->ulid, 'name' => 'Grade 7 A']], $this->getJson('/api/v1/behaviour/options')->json('sections'));
        $this->assertSame(['Amina Otieno', 'Brian Otieno'],
            array_column($this->getJson("/api/v1/behaviour/sections/{$this->a->ulid}/students")->assertOk()->json('data'), 'name'));
        $this->write(['amina', 'brian'], 'Helping others')->assertCreated()->assertJsonPath('count', 2);
        $this->write(['chebet'], 'Helping others')->assertUnprocessable()->assertJsonPath('errors.students.0', 'You may only write for students you teach.');
        $this->write(['amina'], 'Helping others', ['happened_on' => '2026-10-21'])->assertUnprocessable()
            ->assertJsonPath('errors.happened_on.0', 'The day must be from one year ago to today.');
        $this->write(['amina'], 'Helping others', ['happened_on' => '2025-10-19'])->assertUnprocessable();
        $this->write(['amina'], 'Helping others', ['happened_on' => '2025-10-20'])->assertCreated();

        $row = $this->getJson('/api/v1/behaviour')->assertOk()->json('data.0');
        $this->assertSame(['merit', 'Helping others', 'Follow up with the counsellor.', 'Tom Teacher', true],
            [$row['kind'], $row['category'], $row['staff_note'], $row['by'], $row['can_change']]);

        // A teacher with no classes writes for nobody and sees nothing.
        $this->switchTo($this->other)->fromApp();
        $this->getJson("/api/v1/behaviour/sections/{$this->a->ulid}/students")->assertNotFound();
        $this->write(['amina'], 'Kindness')->assertUnprocessable();
        $this->assertSame([], $this->getJson('/api/v1/behaviour')->json('data'));
        $this->putJson('/api/v1/behaviour/'.$row['id'], ['category' => $this->category('Kindness'), 'happened_on' => '2026-10-20',
            'shared' => true, 'tell_parents' => false])->assertForbidden();

        // The registrar writes for anyone and sees all.
        $this->switchTo($this->registrar)->fromApp();
        $this->write(['chebet'], 'Late to class')->assertCreated();
        $this->assertCount(4, $this->getJson('/api/v1/behaviour')->json('data'));
        $this->assertSame(['incident'], array_column($this->getJson('/api/v1/behaviour?kind=incident')->json('data'), 'kind'));
    }

    public function test_parents_are_told_only_when_the_school_turns_it_on(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->write(['amina'], 'Helping others')->assertCreated();
        $this->assertSame([], $this->told($this->parents['amina']), 'Off at first (D146).');

        $this->switchTo($this->registrar)->fromApp();
        $this->putJson('/api/v1/behaviour/settings', ['tell_parents' => true])->assertOk()->assertJsonPath('tell_parents', true);
        $this->switchTo($this->teacher)->fromApp();
        // Telling parents also shares it with the family.
        $this->write(['amina'], 'Helping others', ['shared' => false])->assertCreated();
        $this->assertTrue($this->getJson('/api/v1/behaviour')->json('data.0.shared'));
        $this->write(['brian'], 'Late to class', ['tell_parents' => false, 'shared' => false])->assertCreated();
        $this->assertSame(['Well done, Amina'], $this->told($this->parents['amina']));
        $this->assertSame([], $this->told($this->parents['brian']));

        // Ticked later: told then, and only once.
        $id = collect($this->getJson('/api/v1/behaviour')->json('data'))->firstWhere('student', 'Brian Otieno')['id'];
        $change = ['category' => $this->category('Late to class'), 'happened_on' => '2026-10-20', 'shared' => false, 'tell_parents' => true];
        $this->putJson("/api/v1/behaviour/$id", $change)->assertOk()->assertJsonPath('shared', true)->assertJsonPath('told', true);
        $this->putJson("/api/v1/behaviour/$id", $change)->assertOk();
        $this->assertSame(['A note about Brian'], $this->told($this->parents['brian']));
    }

    public function test_families_see_shared_records_without_the_staff_note(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->write(['amina'], 'Helping others', ['tell_parents' => false])->assertCreated();
        $this->write(['amina'], 'Late to class', ['tell_parents' => false, 'shared' => false])->assertCreated();

        foreach ([$this->parents['amina'], $this->amina] as $viewer) {
            $this->switchTo($viewer)->fromApp();
            $list = $this->getJson('/api/v1/behaviour/portal/'.$this->students['amina']->ulid)->assertOk()->json('data');
            $this->assertSame([['merit', 'Helping others', '2026-10-20', 'Helped a new pupil find the library.']],
                array_map(fn (array $r): array => [$r['kind'], $r['category'], $r['happened_on'], $r['details']], $list));
            $this->assertArrayNotHasKey('staff_note', $list[0]);
        }

        $card = collect($this->getJson('/api/v1/portal/me')->json('cards'))->firstWhere('key', 'behaviour.child');
        $this->assertSame(['1', '0'], array_column($card['lines'] ?? [], 'value'), 'Only shared records count.');
        $this->switchTo($this->parents['brian'])->fromApp();
        $this->getJson('/api/v1/behaviour/portal/'.$this->students['amina']->ulid)->assertNotFound();
    }

    public function test_a_hidden_category_stays_on_old_records(): void
    {
        $this->actingAs($this->registrar)->fromApp();
        $uniform = $this->category('Uniform');
        $this->write(['amina'], 'Uniform', ['tell_parents' => false])->assertCreated();
        $id = $this->getJson('/api/v1/behaviour')->json('data.0.id');
        $this->putJson("/api/v1/behaviour/categories/$uniform", ['name' => 'Uniform', 'active' => false])->assertOk();

        $this->putJson("/api/v1/behaviour/$id", ['category' => $uniform, 'happened_on' => '2026-10-19', 'details' => 'Again', 'shared' => true,
            'tell_parents' => false])->assertOk()->assertJsonPath('category', 'Uniform')->assertJsonPath('happened_on', '2026-10-19');
        $this->write(['brian'], 'Helping others', ['category' => $uniform])->assertUnprocessable()->assertJsonPath('errors.category.0', 'Choose a category.');

        $this->deleteJson("/api/v1/behaviour/$id")->assertOk();
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => BehaviourRecord::query()->count()));
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'behaviour', false);
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/behaviour')->assertForbidden();
        $this->switchTo($this->amina)->fromApp();
        $this->assertNotContains('behaviour.child', array_column($this->getJson('/api/v1/portal/me')->json('cards'), 'key'));
    }
}
