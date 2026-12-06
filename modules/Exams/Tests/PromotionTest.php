<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Exams\Models\PromotionRun;
use Modules\Exams\Promotions;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;
use Tests\TestCase;

final class PromotionTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    private string $nextYear;

    private string $grade2A;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // Amina 67.77 (passes all), Brian 66 (fails Maths), Chebet 70, Dawit (section B) has no marks.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['state' => 'excused']])->assertOk();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60], 'Chebet' => ['score' => 70]])->assertOk();
        $this->save('End of term', 'English', ['Amina' => ['score' => 70], 'Brian' => ['score' => 90]])->assertOk();
        $this->save('End of term', 'French', ['Amina' => ['score' => 50]])->assertOk();

        // Grade 2 (the last class) has only section A and also offers French.
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 2', 'level' => 'primary'])->assertCreated()->json();
        $this->grade2A = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->grade2A", ['name' => 'A'])->assertOk();
        $this->putJson("/api/v1/academic/classes/{$class['id']}/subjects", ['subjects' => [
            ['subject' => $this->subjects['MAT'], 'is_elective' => false],
            ['subject' => $this->subjects['FRE'], 'is_elective' => true],
        ]])->assertOk();
        $this->students['Eden'] = (string) $this->postJson('/api/v1/students', [
            'first_name' => 'Eden', 'last_name' => 'Bekele', 'gender' => 'female', 'date_of_birth' => '2018-03-02',
            'admitted_on' => '2026-09-01', 'section' => $this->grade2A,
        ])->assertCreated()->json('id');

        $this->nextYear = (string) $this->postJson('/api/v1/academic/years', ['name' => '2027/2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31'])
            ->assertCreated()->json('id');
    }

    private function start(?string $to = null): TestResponse
    {
        return $this->postJson('/api/v1/exams/promotion', ['from' => $this->year, 'to' => $to ?? $this->nextYear]);
    }

    /**
     * @return array<string, array<string, mixed>> student name => item
     */
    private function items(TestResponse $response): array
    {
        return collect($response->json('run.items'))->keyBy('student.name')->all();
    }

    private function enrollment(string $student, string $year): ?Enrollment
    {
        return $this->inSchool($this->school, fn () => Enrollment::query()
            ->where('student_id', Student::query()->where('ulid', $student)->value('id'))
            ->where('academic_year_id', AcademicYear::query()->where('ulid', $year)->value('id'))
            ->orderByDesc('id')->first());
    }

    public function test_suggestions_follow_the_results_and_the_class_ladder(): void
    {
        $response = $this->start()->assertCreated()->assertJsonPath('run.status', 'draft')->assertJsonPath('unpublished_exams', 2);
        $items = $this->items($response);

        $this->assertSame(['promote', 'Grade 2 A', 67.77, 0, null], [$items['Amina Otieno']['suggestion'], $items['Amina Otieno']['to_section']['label'],
            $items['Amina Otieno']['average'], $items['Amina Otieno']['failed'], $items['Amina Otieno']['reason']]);
        $this->assertSame(['promote', 1], [$items['Brian Otieno']['suggestion'], $items['Brian Otieno']['failed']]);
        // Section B does not exist in Grade 2: the first section is used.
        $this->assertSame(['promote', 'Grade 2 A', 'No results: please check.'], [$items['Dawit Otieno']['suggestion'],
            $items['Dawit Otieno']['to_section']['label'], $items['Dawit Otieno']['reason']]);
        // Grade 2 is the last class.
        $this->assertSame(['finish', null], [$items['Eden Bekele']['suggestion'], $items['Eden Bekele']['to_section']]);
        $this->assertSame(['promote' => null, 'repeat' => $this->grade2A], $items['Eden Bekele']['defaults']);
        $this->assertSame(['promote' => $this->grade2A, 'repeat' => $this->sectionB], $items['Dawit Otieno']['defaults']);
        $this->assertCount(5, $items);

        // Starting again shows the same draft.
        $this->assertSame($response->json('run.id'), $this->start()->assertCreated()->json('run.id'));
    }

    public function test_the_pass_mark_failed_subjects_and_must_pass_subjects_make_students_repeat(): void
    {
        $this->putJson('/api/v1/exams/settings', ['must_pass' => [$this->subjects['MAT']]])->assertOk()->assertJsonPath('must_pass', [$this->subjects['MAT']]);
        $items = $this->items($this->start()->assertCreated());
        $this->assertSame(['repeat', 'Grade 1 A', 'Failed Mathematics (must pass).'], [$items['Brian Otieno']['suggestion'],
            $items['Brian Otieno']['to_section']['label'], $items['Brian Otieno']['reason']]);

        $run = $this->start()->json('run.id');
        $this->deleteJson("/api/v1/exams/promotion/$run")->assertNoContent();
        $this->putJson('/api/v1/exams/settings', ['must_pass' => [], 'pass_mark' => 68, 'max_failed_subjects' => 0])->assertOk();
        $items = $this->items($this->start()->assertCreated());

        $this->assertSame('Average 67.77% is below the pass mark (68%).', $items['Amina Otieno']['reason']);
        $this->assertSame('repeat', $items['Brian Otieno']['suggestion']);
        $this->assertSame(['promote', null], [$items['Chebet Otieno']['suggestion'], $items['Chebet Otieno']['reason']]);

        $this->putJson('/api/v1/exams/settings', ['pass_mark' => 50])->assertOk();
        $this->deleteJson('/api/v1/exams/promotion/'.$this->start()->json('run.id'))->assertNoContent();
        $this->assertSame('1 failed subjects (at most 0 allowed).', $this->items($this->start())['Brian Otieno']['reason']);

        // A subject from nowhere is refused.
        $this->putJson('/api/v1/exams/settings', ['must_pass' => ['01JUNKNOWNSUBJECT000000000']])->assertUnprocessable();
    }

    public function test_must_pass_subjects_are_checked_and_deleted_ones_drop_out(): void
    {
        $this->putJson('/api/v1/exams/settings', ['must_pass' => [$this->subjects['MAT'], $this->subjects['MAT']]])->assertJsonValidationErrors('must_pass.0');
        $this->putJson('/api/v1/exams/settings', ['must_pass' => [$this->subjects['MAT'], $this->subjects['ENG']]])->assertOk()
            ->assertJsonPath('must_pass', [$this->subjects['ENG'], $this->subjects['MAT']]);
        $this->deleteJson("/api/v1/academic/subjects/{$this->subjects['ENG']}")->assertSuccessful();
        $this->getJson('/api/v1/exams/setup')->assertJsonPath('settings.must_pass', [$this->subjects['MAT']]);
    }

    public function test_saving_moves_everyone_in_one_go(): void
    {
        $response = $this->start();
        $items = $this->items($response);
        $run = (string) $response->json('run.id');
        // The office keeps Chebet back and Dawit leaves.
        $this->patchJson("/api/v1/exams/promotion/$run", ['items' => [$items['Chebet Otieno']['id']], 'decision' => 'repeat', 'section' => $this->sectionB])
            ->assertOk();
        $this->patchJson("/api/v1/exams/promotion/$run", ['items' => [$items['Dawit Otieno']['id']], 'decision' => 'leave'])->assertOk();
        $this->patchJson("/api/v1/exams/promotion/$run", ['items' => [$items['Brian Otieno']['id']], 'decision' => 'promote'])
            ->assertJsonValidationErrors('section');

        $this->postJson("/api/v1/exams/promotion/$run/apply")->assertOk()
            ->assertJsonPath('counts', ['promoted' => 2, 'repeating' => 1, 'finished' => 1, 'left' => 1, 'skipped' => 0])
            ->assertJsonPath('run.status', 'done');

        $amina = $this->enrollment($this->students['Amina'], $this->nextYear);
        $this->assertSame(['2027-09-01', null], [$amina?->starts_on->toDateString(), $amina?->ends_on]);
        $this->assertSame('2027-07-31', $this->enrollment($this->students['Amina'], $this->year)?->ends_on?->toDateString());
        $this->assertSame($this->grade2A, $this->inSchool($this->school, fn () => $amina?->section?->ulid));
        $this->assertSame($this->sectionB, $this->inSchool($this->school, fn () => $this->enrollment($this->students['Chebet'], $this->nextYear)?->section?->ulid));

        $this->inSchool($this->school, function (): void {
            // French goes with Amina: Grade 2 offers it too.
            $this->assertSame(1, StudentSubject::query()->where('student_id', Student::query()->where('ulid', $this->students['Amina'])->value('id'))
                ->where('academic_year_id', AcademicYear::query()->where('ulid', $this->nextYear)->value('id'))->count());
            $eden = Student::query()->where('ulid', $this->students['Eden'])->firstOrFail();
            $dawit = Student::query()->where('ulid', $this->students['Dawit'])->firstOrFail();
            $this->assertSame(['alumni', '2027-07-31', 'Finished school'], [$eden->status, $eden->left_on?->toDateString(), $eden->left_reason]);
            $this->assertSame(['left', '2027-07-31'], [$dawit->status, $dawit->left_on?->toDateString()]);
            $this->assertSame(0, Enrollment::query()->whereIn('student_id', [$eden->id, $dawit->id])->whereNull('ends_on')->count());
            $this->assertSame(1, ActivityEntry::query()->where('action', 'promotion.done')->count());
        });

        // Done is done.
        $this->postJson("/api/v1/exams/promotion/$run/apply")->assertJsonValidationErrors('run');
        $this->patchJson("/api/v1/exams/promotion/$run", ['items' => [$items['Amina Otieno']['id']], 'decision' => 'finish'])->assertJsonValidationErrors('run');
        $this->deleteJson("/api/v1/exams/promotion/$run")->assertJsonValidationErrors('run');
        $this->start()->assertJsonValidationErrors('from');
    }

    public function test_a_full_section_stops_the_save_and_nothing_changes(): void
    {
        $this->putJson("/api/v1/academic/sections/$this->grade2A", ['name' => 'A', 'capacity' => 2])->assertOk();
        $response = $this->start();
        $this->assertSame([['label' => 'Grade 2 A', 'planned' => 4, 'capacity' => 2]], array_map(
            fn (array $f): array => ['label' => $f['label'], 'planned' => $f['planned'], 'capacity' => $f['capacity']], $response->json('run.fill')));

        $this->postJson('/api/v1/exams/promotion/'.$response->json('run.id').'/apply')
            ->assertJsonPath('errors.capacity.0', 'Grade 2 A would have 4 students (room for 2).');
        $this->assertNull($this->enrollment($this->students['Amina'], $this->nextYear));
        $this->assertNull($this->enrollment($this->students['Eden'], $this->year)?->ends_on);
        $this->assertSame('draft', $this->inSchool($this->school, fn () => PromotionRun::query()->value('status')));
    }

    public function test_students_who_left_or_were_placed_by_hand_are_skipped(): void
    {
        $run = (string) $this->start()->json('run.id');
        $this->postJson("/api/v1/students/{$this->students['Brian']}/leave", ['status' => 'left', 'left_on' => '2027-03-01', 'reason' => 'Moved'])->assertOk();
        // The office already put Dawit in Grade 1 A for next year.
        $this->postJson("/api/v1/students/{$this->students['Dawit']}/enrollments", ['section' => $this->sectionA, 'year' => $this->nextYear, 'starts_on' => '2027-09-01'])
            ->assertSuccessful();

        // Brian no longer takes a place in Grade 2 A.
        $this->assertSame(3, $this->getJson('/api/v1/exams/promotion?from='.$this->year)->json('run.fill.0.planned'));
        $this->postJson("/api/v1/exams/promotion/$run/apply")->assertOk()->assertJsonPath('counts.skipped', 2)->assertJsonPath('counts.promoted', 2);
        $this->assertSame($this->sectionA, $this->inSchool($this->school, fn () => $this->enrollment($this->students['Dawit'], $this->nextYear)?->section?->ulid));
        $this->assertSame('2027-07-31', $this->enrollment($this->students['Dawit'], $this->year)?->ends_on?->toDateString());
        $this->assertNull($this->enrollment($this->students['Brian'], $this->nextYear));
    }

    public function test_a_big_list_is_made_class_by_class(): void
    {
        $run = $this->inSchool($this->school, function () {
            $promotions = app(Promotions::class);
            $run = $promotions->start($this->owner, AcademicYear::query()->where('ulid', $this->year)->firstOrFail(),
                AcademicYear::query()->where('ulid', $this->nextYear)->firstOrFail());
            // No time left: one class per round (Grade 1 A, Grade 1 B, Grade 2 A).
            $this->assertSame(['done' => 3, 'total' => 5], $promotions->prepare($run, 0.0));
            $this->assertSame('preparing', $run->status);

            return $run;
        });

        $this->getJson('/api/v1/exams/promotion?from='.$this->year)->assertJsonPath('run.status', 'preparing')
            ->assertJsonPath('run.progress.done', 3)->assertJsonPath('run.items', []);
        $this->postJson("/api/v1/exams/promotion/{$run->ulid}/apply")->assertJsonPath('errors.run.0', 'The list is still being made. Wait until it is ready.');

        $this->inSchool($this->school, fn () => $this->assertSame(['done' => 4, 'total' => 5], app(Promotions::class)->prepare($run->refresh(), 0.0)));
        $this->postJson("/api/v1/exams/promotion/{$run->ulid}/prepare")->assertOk()->assertJsonPath('run.status', 'draft')->assertJsonCount(5, 'run.items');
        // A late extra round changes nothing; the list was logged once.
        $this->postJson("/api/v1/exams/promotion/{$run->ulid}/prepare")->assertOk()->assertJsonCount(5, 'run.items');
        $this->inSchool($this->school, fn () => $this->assertSame(1, ActivityEntry::query()->where('action', 'promotion.started')->count()));
        $this->postJson("/api/v1/exams/promotion/{$run->ulid}/apply")->assertOk()->assertJsonPath('counts.promoted', 4);
    }

    public function test_the_target_year_must_be_later_and_open(): void
    {
        $earlier = (string) $this->postJson('/api/v1/academic/years', ['name' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31'])->json('id');
        $this->start($earlier)->assertJsonPath('errors.to.0', 'Choose a later year to move the students into.');
        $this->start($this->year)->assertJsonValidationErrors('to');
        $this->postJson("/api/v1/academic/years/$this->nextYear/archive")->assertOk();
        $this->start()->assertJsonValidationErrors('year');
        $this->postJson('/api/v1/exams/promotion', ['from' => $this->year, 'to' => 'nope'])->assertJsonValidationErrors('from');
    }

    public function test_only_whole_school_staff_with_the_right_may_promote_and_schools_stay_apart(): void
    {
        $run = (string) $this->start()->json('run.id');

        $this->actingAs($this->mathsTeacher)->getJson('/api/v1/exams/promotion?from='.$this->year)->assertForbidden();
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->actingAs($registrar)->getJson('/api/v1/exams/promotion?from='.$this->year)->assertOk()->assertJsonPath('run.id', $run);

        $other = $this->makeSchool();
        $stranger = $this->withRole($other, DefaultRoles::OWNER);
        $this->actingAs($stranger)->postJson("/api/v1/exams/promotion/$run/apply")->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/exams/promotion?from='.$this->year)->assertNotFound();
    }

    public function test_the_ladder_keeps_centre_levels_apart(): void
    {
        $this->inSchool($this->school, function (): void {
            $tuition1 = SchoolClass::query()->create(['name' => 'Maths 1', 'level' => 'tuition', 'sort' => 1]);
            $tuition2 = SchoolClass::query()->create(['name' => 'Maths 2', 'level' => 'tuition', 'sort' => 50]);
            $kg = SchoolClass::query()->create(['name' => 'KG 3', 'level' => 'kg', 'sort' => 0]);
            $grade10 = SchoolClass::query()->create(['name' => 'Grade 10', 'level' => 'primary', 'sort' => 0]);
            $ladder = app(Promotions::class)->ladder();
            $grade1 = SchoolClass::query()->where('name', 'Grade 1')->value('id');

            $this->assertSame('Grade 1', $ladder[$kg->id]->name ?? null);
            $this->assertSame('Grade 2', $ladder[$grade1]->name ?? null);
            $this->assertSame('Grade 10', $ladder[SchoolClass::query()->where('name', 'Grade 2')->value('id')]->name ?? null);
            $this->assertArrayNotHasKey($grade10->id, $ladder);
            $this->assertSame('Maths 2', $ladder[$tuition1->id]->name ?? null);
            $this->assertArrayNotHasKey($tuition2->id, $ladder);
        });
    }
}
