<?php

declare(strict_types=1);

namespace Modules\Diary\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentSubject;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

/** Class diary: own lessons, from the timetable, families per class switch (Phase 7 step 5, D160). */
final class DiaryTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    private User $teacher;

    private User $mother;

    private User $amina;

    private Student $child;

    private SchoolClass $class;

    private Section $a;

    private Section $b;

    private Subject $maths;

    private Subject $french;

    private TimetableEntry $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-21 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->mother = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->amina = $this->withRole($this->school, DefaultRoles::STUDENT);

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $this->class = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $this->a = Section::factory()->create(['class_id' => $this->class->id, 'name' => 'A']);
            $this->b = Section::factory()->create(['class_id' => $this->class->id, 'name' => 'B']);
            $this->maths = Subject::factory()->create(['name' => 'Mathematics']);
            $this->french = Subject::factory()->create(['name' => 'French']);
            ClassSubject::factory()->create(['class_id' => $this->class->id, 'subject_id' => $this->maths->id, 'is_elective' => false]);
            ClassSubject::factory()->create(['class_id' => $this->class->id, 'subject_id' => $this->french->id, 'is_elective' => true]);
            $membership = Membership::query()->where('user_id', $this->teacher->id)->value('id');
            TeacherAssignment::query()->create(['membership_id' => $membership, 'section_id' => $this->a->id, 'subject_id' => $this->maths->id]);
            TeacherAssignment::query()->create(['membership_id' => $membership, 'section_id' => $this->a->id, 'subject_id' => $this->french->id]);
            $period = Period::factory()->create(['bell_schedule_id' => BellSchedule::factory()->create()->id, 'name' => 'P2', 'starts_at' => '08:40', 'ends_at' => '09:20']);
            $this->lesson = TimetableEntry::factory()->create(['academic_year_id' => $year->id, 'section_id' => $this->a->id, 'weekday' => 3,
                'period_id' => $period->id, 'subject_id' => $this->maths->id, 'teacher_id' => $membership]);
            $this->child = Student::factory()->create(['first_name' => 'Amina', 'user_id' => $this->amina->id]);
            Enrollment::factory()->create(['student_id' => $this->child->id, 'academic_year_id' => $year->id, 'section_id' => $this->a->id]);
            StudentGuardian::factory()->create(['student_id' => $this->child->id, 'guardian_id' => Guardian::factory()->create(['user_id' => $this->mother->id])->id]);
            // Amina does not take French.
            StudentSubject::query()->delete();
        });
    }

    public function test_a_teacher_writes_from_a_lesson_or_a_class(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-10-21', 'taught' => ' Fractions: halves. '])
            ->assertCreated()->json('id');
        $this->postJson('/api/v1/diary', ['section' => $this->a->ulid, 'subject' => $this->french->ulid, 'on_date' => '2026-10-20', 'taught' => 'Greetings'])->assertCreated();
        $rows = $this->getJson('/api/v1/diary')->assertOk()->json('data');
        $this->assertSame([['2026-10-21', 'Mathematics', 'P2 08:40–09:20', 'Fractions: halves.', 'Tom Teacher'], ['2026-10-20', 'French', null, 'Greetings', 'Tom Teacher']],
            array_map(fn (array $r): array => [$r['on_date'], $r['subject'], $r['lesson'], $r['taught'], $r['by']], $rows));

        // Not taught here, future, too old, empty.
        $this->postJson('/api/v1/diary', ['section' => $this->b->ulid, 'subject' => $this->maths->ulid, 'on_date' => '2026-10-21', 'taught' => 'x'])
            ->assertUnprocessable()->assertJsonPath('errors.section.0', 'You may only write the diary of what you teach.');
        $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-10-22', 'taught' => 'x'])->assertUnprocessable()
            ->assertJsonPath('errors.on_date.0', 'The day must be from 60 days ago to today.');
        $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-08-21', 'taught' => 'x'])->assertUnprocessable();
        $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-08-22', 'taught' => 'x'])->assertCreated();
        $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-10-21', 'taught' => '  '])->assertUnprocessable();

        $this->putJson("/api/v1/diary/$id", ['taught' => 'Fractions: halves and quarters.'])->assertOk();
        $other = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($other)->fromApp();
        $this->putJson("/api/v1/diary/$id", ['taught' => 'Mine'])->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/diary')->json('data'));
        $this->getJson('/api/v1/diary/visibility')->assertForbidden();
    }

    public function test_families_see_it_only_where_the_class_shows_it(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->postJson('/api/v1/diary', ['lesson' => $this->lesson->ulid, 'on_date' => '2026-10-21', 'taught' => 'Fractions'])->assertCreated();
        $this->postJson('/api/v1/diary', ['section' => $this->a->ulid, 'subject' => $this->french->ulid, 'on_date' => '2026-10-21', 'taught' => 'Greetings'])->assertCreated();
        // Families see the last 30 days: 21 September is in, 20 September is not.
        foreach (['2026-09-21' => 'Counting', '2026-09-20' => 'Shapes'] as $day => $taught) {
            $this->postJson('/api/v1/diary', ['section' => $this->a->ulid, 'subject' => $this->maths->ulid, 'on_date' => $day, 'taught' => $taught])->assertCreated();
        }

        $this->switchTo($this->mother)->fromApp();
        $this->getJson('/api/v1/diary/portal/'.$this->child->ulid)->assertOk()->assertJsonPath('shown', false)->assertJsonPath('data', []);
        $this->assertNotContains('diary.child', array_column($this->getJson('/api/v1/portal/children/'.$this->child->ulid)->json('cards'), 'key'));

        $this->switchTo($this->principal)->fromApp();
        $this->putJson('/api/v1/diary/visibility', ['classes' => ['nope']])->assertUnprocessable();
        $this->putJson('/api/v1/diary/visibility', ['classes' => [$this->class->ulid]])->assertOk()->assertJsonPath('data.0.visible', true);

        // The elective she does not take is left out; no staff names for families.
        foreach ([$this->mother, $this->amina] as $viewer) {
            $this->switchTo($viewer)->fromApp();
            $data = $this->getJson('/api/v1/diary/portal/'.$this->child->ulid)->assertOk()->assertJsonPath('shown', true)->json('data');
            $this->assertSame([['Mathematics', 'Fractions'], ['Mathematics', 'Counting']], array_map(fn (array $r): array => [$r['subject'], $r['taught']], $data));
            $this->assertArrayNotHasKey('by', $data[0]);
        }

        $this->assertSame([['label' => 'diary.portal.latest', 'value' => 'Mathematics: Fractions'], ['label' => 'diary.portal.latest', 'value' => 'Mathematics: Counting']],
            collect($this->getJson('/api/v1/portal/me')->json('cards'))->firstWhere('key', 'diary.child')['lines'] ?? null);
        $stranger = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->switchTo($stranger)->fromApp();
        $this->getJson('/api/v1/diary/portal/'.$this->child->ulid)->assertNotFound();
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'diary', false);
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/diary')->assertForbidden();
    }
}
