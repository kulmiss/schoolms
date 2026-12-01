<?php

declare(strict_types=1);

namespace Modules\Academic\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Tests\TestCase;

final class AcademicTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool();
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    private function year(string $name, string $from, string $to): string
    {
        return (string) $this->postJson('/api/v1/academic/years', ['name' => $name, 'starts_on' => $from, 'ends_on' => $to])
            ->assertCreated()->json('id');
    }

    private function newClass(string $name = 'Grade 1', string $level = 'primary'): string
    {
        return (string) $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => $level])->assertCreated()->json('id');
    }

    private function membershipUlid(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    public function test_the_first_year_is_current_and_years_never_overlap(): void
    {
        $first = $this->year('2026/2027', '2026-09-01', '2027-07-31');
        $this->getJson('/api/v1/academic/years')->assertJsonPath('data.0.is_current', true);

        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2027-07-31', 'ends_on' => '2028-06-30'])
            ->assertStatus(422)->assertJsonValidationErrors('starts_on');
        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2027-08-01', 'ends_on' => '2027-08-20'])
            ->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2027-08-01', 'ends_on' => '2029-12-31'])
            ->assertStatus(422)->assertJsonValidationErrors('ends_on');
        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2027-08-01', 'ends_on' => '2027-07-01'])
            ->assertStatus(422);

        $second = $this->year('2027/2028', '2027-08-01', '2028-07-31');
        $this->getJson('/api/v1/academic/years')->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.is_current', false);

        $this->postJson("/api/v1/academic/years/$second/current")->assertOk()->assertJsonPath('is_current', true);
        $current = collect($this->getJson('/api/v1/academic/years')->json('data'))->where('is_current', true)->pluck('id')->all();
        $this->assertSame([$second], $current);
        $this->assertNotSame($first, $second);
    }

    public function test_an_archived_year_is_read_only(): void
    {
        $old = $this->year('2025/2026', '2025-09-01', '2026-07-31');
        $new = $this->year('2026/2027', '2026-09-01', '2027-07-31');
        $term = $this->postJson("/api/v1/academic/years/$old/terms", ['name' => 'Term 1', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20'])
            ->assertCreated()->json('id');

        $this->postJson("/api/v1/academic/years/$old/archive")->assertStatus(409);
        $this->postJson("/api/v1/academic/years/$new/current")->assertOk();
        $this->postJson("/api/v1/academic/years/$old/archive")->assertOk()->assertJsonPath('archived', true);

        $this->putJson("/api/v1/academic/years/$old", ['name' => 'Y', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31'])->assertStatus(409);
        $this->postJson("/api/v1/academic/years/$old/terms", ['name' => 'T2', 'starts_on' => '2026-01-05', 'ends_on' => '2026-03-31'])->assertStatus(409);
        $this->putJson("/api/v1/academic/terms/$term", ['name' => 'T', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20'])->assertStatus(409);
        $this->deleteJson("/api/v1/academic/terms/$term")->assertStatus(409);
        $this->deleteJson("/api/v1/academic/years/$old")->assertStatus(409);
        $this->postJson("/api/v1/academic/years/$old/current")->assertStatus(409);

        $this->postJson("/api/v1/academic/years/$old/unarchive")->assertOk()->assertJsonPath('archived', false);
        $this->putJson("/api/v1/academic/terms/$term", ['name' => 'Term one', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20'])->assertOk();
    }

    public function test_terms_stay_inside_their_year_and_never_overlap(): void
    {
        $year = $this->year('2026/2027', '2026-09-01', '2027-07-31');
        $url = "/api/v1/academic/years/$year/terms";

        $this->postJson($url, ['name' => 'T0', 'starts_on' => '2026-08-31', 'ends_on' => '2026-12-20'])->assertStatus(422);
        $this->postJson($url, ['name' => 'T0', 'starts_on' => '2027-06-01', 'ends_on' => '2027-08-01'])->assertStatus(422);
        $t1 = $this->postJson($url, ['name' => 'Term 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-20'])->assertCreated()->json('id');
        $this->postJson($url, ['name' => 'Term 2', 'starts_on' => '2026-12-20', 'ends_on' => '2027-03-31'])->assertStatus(422);
        $this->postJson($url, ['name' => 'Term 2', 'starts_on' => '2027-01-05', 'ends_on' => '2027-03-31'])->assertCreated();

        // A term can be moved over its own old dates.
        $this->putJson("/api/v1/academic/terms/$t1", ['name' => 'Term 1', 'starts_on' => '2026-09-02', 'ends_on' => '2026-12-21'])->assertOk();

        // The year cannot shrink past its terms.
        $this->putJson("/api/v1/academic/years/$year", ['name' => 'Y', 'starts_on' => '2026-10-01', 'ends_on' => '2027-07-31'])
            ->assertStatus(422)->assertJsonValidationErrors('starts_on');

        $this->getJson('/api/v1/academic/years')->assertJsonPath('data.0.terms.0.name', 'Term 1')->assertJsonPath('data.0.terms.1.name', 'Term 2');
    }

    public function test_a_deleted_year_goes_to_the_bin_and_cannot_come_back_over_another_year(): void
    {
        $this->year('2026/2027', '2026-09-01', '2027-07-31');
        $old = $this->year('2025/2026', '2025-09-01', '2026-07-31');
        $term = $this->postJson("/api/v1/academic/years/$old/terms", ['name' => 'T', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20'])->json('id');

        $this->deleteJson("/api/v1/academic/years/$old")->assertOk();
        $this->putJson("/api/v1/academic/terms/$term", ['name' => 'T', 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-20'])->assertNotFound();
        $this->getJson('/api/v1/recycle-bin/academic_year')->assertJsonPath('data.0.label', '2025/2026');

        $this->year('2025 again', '2025-09-01', '2026-07-31');
        $this->postJson("/api/v1/recycle-bin/academic_year/$old/restore")->assertStatus(409);
    }

    public function test_a_new_class_gets_section_a_and_names_are_unique(): void
    {
        $id = $this->newClass('Grade 1');
        $this->getJson('/api/v1/academic/classes')->assertJsonPath('data.0.sections.0.name', 'A');

        $this->postJson('/api/v1/academic/classes', ['name' => ' grade 1 ', 'level' => 'primary'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 2', 'level' => 'university'])->assertStatus(422)->assertJsonValidationErrors('level');
        $this->putJson("/api/v1/academic/classes/$id", ['name' => 'Grade One', 'level' => 'primary', 'sort' => 1])->assertOk()->assertJsonPath('name', 'Grade One');
    }

    public function test_class_levels_follow_the_school_levels_when_set(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['school.levels' => ['kg']]));

        $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertStatus(422);
        $this->postJson('/api/v1/academic/classes', ['name' => 'Nursery', 'level' => 'kg'])->assertCreated();
    }

    public function test_sections_rules(): void
    {
        $class = $this->newClass();
        $first = $this->getJson('/api/v1/academic/classes')->json('data.0.sections.0.id');
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $branch = $this->inSchool($this->school, fn () => Branch::factory()->create(['code' => 'NORTH']))->ulid;
        $foreignBranch = $this->inSchool($this->makeSchool(), fn () => Branch::factory()->create())->ulid;

        $url = "/api/v1/academic/classes/$class/sections";
        $this->postJson($url, ['name' => 'a'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson($url, ['name' => 'A', 'branch' => $branch])->assertCreated()->assertJsonPath('branch.name', $this->inSchool($this->school, fn () => Branch::query()->where('ulid', $branch)->value('name')));
        $this->postJson($url, ['name' => 'B', 'branch' => $foreignBranch])->assertStatus(422)->assertJsonValidationErrors('branch');
        $this->postJson($url, ['name' => 'B', 'class_teacher' => $this->membershipUlid($parent)])->assertStatus(422)->assertJsonValidationErrors('class_teacher');
        $b = $this->postJson($url, ['name' => 'B', 'capacity' => 40, 'class_teacher' => $this->membershipUlid($teacher)])
            ->assertCreated()->assertJsonPath('class_teacher.name', $teacher->name)->json('id');

        $this->deleteJson("/api/v1/academic/sections/$b")->assertOk();
        $this->deleteJson("/api/v1/academic/sections/$first")->assertOk();
        $last = collect($this->getJson('/api/v1/academic/classes')->json('data.0.sections'))->pluck('id')->first();
        $this->deleteJson("/api/v1/academic/sections/$last")->assertStatus(409);

        // A section cannot come back while its class is in the bin.
        $this->deleteJson("/api/v1/academic/classes/$class")->assertOk();
        $this->putJson("/api/v1/academic/sections/$last", ['name' => 'Z'])->assertNotFound();
        $this->postJson("/api/v1/recycle-bin/section/$b/restore")->assertStatus(409);
    }

    public function test_a_class_cannot_come_back_over_a_class_with_the_same_name(): void
    {
        $id = $this->newClass('Grade 1');
        $this->deleteJson("/api/v1/academic/classes/$id")->assertOk();
        $this->newClass('GRADE 1');

        $this->postJson("/api/v1/recycle-bin/class/$id/restore")->assertStatus(409);
    }

    public function test_subjects_and_class_subjects(): void
    {
        $maths = $this->postJson('/api/v1/academic/subjects', ['name' => 'Mathematics', 'code' => 'math'])->assertCreated()->assertJsonPath('code', 'MATH')->json('id');
        $this->postJson('/api/v1/academic/subjects', ['name' => 'Maths 2', 'code' => 'MATH'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/academic/subjects', ['name' => 'Bad', 'code' => 'MA TH'])->assertStatus(422);
        $art = $this->postJson('/api/v1/academic/subjects', ['name' => 'Art', 'code' => 'ART'])->json('id');
        $foreign = $this->inSchool($this->makeSchool(), fn () => Subject::factory()->create())->ulid;
        $class = $this->newClass();

        $url = "/api/v1/academic/classes/$class/subjects";
        $this->putJson($url, ['subjects' => [['subject' => $foreign, 'is_elective' => false]]])->assertStatus(422);
        $this->putJson($url, ['subjects' => [['subject' => $maths, 'is_elective' => false], ['subject' => $maths, 'is_elective' => true]]])->assertStatus(422);
        $this->putJson($url, ['subjects' => [
            ['subject' => $maths, 'is_elective' => false, 'periods_per_week' => 5],
            ['subject' => $art, 'is_elective' => true],
        ]])->assertOk()->assertJsonPath('subjects.0.name', 'Art')->assertJsonPath('subjects.0.is_elective', true)->assertJsonPath('subjects.1.periods_per_week', 5);

        $this->putJson($url, ['subjects' => [['subject' => $maths, 'is_elective' => false, 'periods_per_week' => 6]]])->assertOk()->assertJsonCount(1, 'subjects');
        $this->putJson($url, ['subjects' => [['subject' => $maths, 'is_elective' => false, 'periods_per_week' => 6]]])->assertOk();

        $rows = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'class.subjects_changed')->orderBy('seq')->get());
        $this->assertCount(2, $rows, 'Saving the same subjects again logs nothing.');
        $this->assertEquals(['old' => ['ART (elective)', 'MATH 5/week'], 'new' => ['MATH 6/week']], $rows[1]->changes['subjects']);

        // A subject in the bin disappears from classes, and comes back with it.
        $this->deleteJson("/api/v1/academic/subjects/$maths")->assertOk();
        $this->getJson('/api/v1/academic/classes')->assertJsonCount(0, 'data.0.subjects');
        $this->postJson("/api/v1/recycle-bin/subject/$maths/restore")->assertOk();
        $this->getJson('/api/v1/academic/classes')->assertJsonCount(1, 'data.0.subjects');
    }

    public function test_rights_teachers_read_parents_see_nothing(): void
    {
        $this->newClass();
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);

        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/academic/classes')->assertOk();
        $this->postJson('/api/v1/academic/classes', ['name' => 'G9', 'level' => 'primary'])->assertForbidden();
        $this->switchTo($parent)->fromApp()->getJson('/api/v1/academic/classes')->assertForbidden();
        $menu = $this->switchTo($teacher)->fromApp()->getJson('/api/v1/auth/session')->json('me.menu');
        $this->assertContains('academic', array_column($menu, 'key'));
    }

    public function test_changes_are_in_the_activity_log_with_sensible_labels(): void
    {
        $class = $this->newClass('Grade 4');
        $this->postJson("/api/v1/academic/classes/$class/sections", ['name' => 'B'])->assertCreated();

        $labels = $this->inSchool($this->school, fn () => ActivityEntry::query()->whereIn('action', ['class.created', 'section.created'])
            ->orderBy('seq')->pluck('subject_label')->all());
        $this->assertSame(['Grade 4', 'Grade 4 A', 'Grade 4 B'], $labels);
        $this->assertSame(1, $this->inSchool($this->school, fn () => SchoolClass::query()->count()));
    }

    public function test_touching_dates_count_as_an_overlap_and_dates_are_logged_as_days(): void
    {
        $this->year('2026/2027', '2026-09-01', '2027-07-31');

        // Ends on the first day of the other year: one shared day = overlap.
        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2025-09-01', 'ends_on' => '2026-09-01'])->assertStatus(422);
        $this->postJson('/api/v1/academic/years', ['name' => 'X', 'starts_on' => '2025-09-01', 'ends_on' => '2026-08-31'])->assertCreated();

        $row = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'academic_year.created')->orderByDesc('seq')->firstOrFail());
        $this->assertSame(['new' => '2026-08-31'], $row->changes['ends_on']);
    }
}
