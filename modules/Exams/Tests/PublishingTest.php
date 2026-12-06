<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\Mark;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Modules\Fraud\Models\FraudAlert;
use Tests\TestCase;

final class PublishingTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // CAT 1 Maths (out of 50): Amina 45.5, Brian absent, Chebet 30.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['score' => 30]])->assertOk();
    }

    private function publishCat(): void
    {
        $exam = $this->exams['CAT 1']['id'];
        $this->patchJson("/api/v1/exams/$exam", ['status' => 'closed'])->assertOk();
        $this->postJson("/api/v1/exams/$exam/publish")->assertOk();
    }

    /**
     * @param  array<string, mixed>  $mark
     */
    private function ask(string $student, array $mark, string $reason = 'Added the marks wrongly'): TestResponse
    {
        return $this->postJson('/api/v1/exams/change-requests', [
            'sheet' => $this->sheetId('CAT 1', 'Mathematics'), 'section' => $this->sectionA, 'student' => $this->students[$student], 'reason' => $reason,
        ] + $mark + ['state' => 'scored']);
    }

    public function test_results_are_published_after_marks_entry_is_closed_and_then_locked(): void
    {
        $exam = $this->exams['CAT 1']['id'];
        $this->postJson("/api/v1/exams/$exam/publish")->assertJsonPath('errors.exam.0', 'Close marks entry first, then publish.');
        $this->patchJson("/api/v1/exams/$exam", ['status' => 'closed'])->assertOk()->assertJsonPath('status', 'closed');

        // Before publishing, the principal sees what is still missing (English and French).
        $missing = $this->getJson("/api/v1/exams/$exam/missing")->assertOk()->json('data');
        $this->assertSame([['English', 'Grade 1 A', 0, 3], ['French', 'Grade 1 A', 0, 1], ['English', 'Grade 1 B', 0, 1], ['Mathematics', 'Grade 1 B', 0, 1]],
            array_map(fn (array $m): array => [$m['subject'], $m['section'], $m['entered'], $m['students']], $missing));

        // Teachers cannot publish.
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->postJson("/api/v1/exams/$exam/publish")->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->postJson("/api/v1/exams/$exam/publish")->assertOk()->assertJsonPath('status', 'published');
        $this->assertNotNull($this->getJson("/api/v1/exams/$exam")->json('published_at'));

        // Locked: no more changes to the exam or its marks, even for the office.
        $this->patchJson("/api/v1/exams/$exam", ['name' => 'X'])->assertJsonPath('errors.exam.0', 'Results of this exam are published. They cannot be changed here.');
        $this->patchJson("/api/v1/exams/$exam", ['status' => 'open'])->assertJsonPath('errors.exam.0', 'Results of this exam are published. They cannot be changed here.');
        $this->deleteJson("/api/v1/exams/$exam")->assertUnprocessable();
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 50]])->assertStatus(423)->assertJsonPath('message', 'Results are locked. Ask the principal.');
    }

    public function test_a_teacher_asks_to_change_a_published_mark_and_the_principal_approves(): void
    {
        $this->publishCat();
        $this->switchTo($this->mathsTeacher)->fromApp();
        $request = $this->ask('Amina', ['score' => 48])->assertCreated()
            ->assertJsonPath('old', '45.50')->assertJsonPath('new', '48.00')->assertJsonPath('status', 'pending')->assertJsonPath('is_big', false)
            ->assertJsonPath('student', 'Amina Otieno')->assertJsonPath('subject', 'Mathematics')->json('id');

        // One waiting change per mark; the same mark again; too short a reason; a wrong mark.
        $this->ask('Amina', ['score' => 49])->assertJsonPath('errors.student.0', 'A change for this mark is already waiting for the principal.');
        $this->ask('Chebet', ['score' => 30])->assertJsonPath('errors.score.0', 'This is the mark already saved.');
        $this->ask('Chebet', ['score' => 31], 'oops')->assertJsonValidationErrors('reason');
        $this->ask('Chebet', ['score' => 51])->assertJsonPath('errors.marks.0', 'Marks must be from 0 to 50, with at most 2 decimals.');
        // The teacher cannot decide.
        $this->postJson("/api/v1/exams/change-requests/$request/approve")->assertForbidden();
        $this->assertSame([$request], array_column($this->getJson('/api/v1/exams/change-requests')->json('data'), 'id'));

        // Another teacher sees nothing and cannot ask for this subject.
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/exams/change-requests')->json('data'));
        $this->ask('Chebet', ['score' => 31])->assertNotFound();

        $this->switchTo($this->owner)->fromApp();
        $this->postJson("/api/v1/exams/change-requests/$request/approve", ['note' => 'Checked the paper'])->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('note', 'Checked the paper');
        $this->postJson("/api/v1/exams/change-requests/$request/refuse")->assertJsonPath('errors.request.0', 'This request was already decided.');
        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('students.0.mark.score', 48)->assertJsonPath('version', 2);

        $this->inSchool($this->school, function (): void {
            $entry = ActivityEntry::query()->where('action', 'marks.change_approved')->sole();
            $this->assertEquals(['old' => '45.50', 'new' => '48.00'], $entry->changes['mark']);
            $this->assertSame(0, ActivityEntry::query()->where('action', 'marks.big_change')->count());
        });
    }

    public function test_a_big_change_is_flagged_and_a_refused_one_changes_nothing(): void
    {
        $this->publishCat();
        // Brian was absent (0); 40 of 50 = 80 points more: flagged for the owner.
        $big = $this->ask('Brian', ['score' => 40])->assertCreated()->assertJsonPath('old', 'Absent')->assertJsonPath('is_big', true)->json('id');
        // Chebet 30 → 20 of 50 = exactly 20 points less: not flagged (big is more than 20, D166).
        $edge = $this->ask('Chebet', ['score' => 20])->assertCreated()->assertJsonPath('is_big', false)->json('id');
        // Amina: remove the mark (it was entered for the wrong student).
        $remove = $this->ask('Amina', ['state' => null])->assertCreated()->assertJsonPath('new', '–')->assertJsonPath('is_big', true)->json('id');

        $this->postJson("/api/v1/exams/change-requests/$big/approve")->assertOk();
        $this->postJson("/api/v1/exams/change-requests/$edge/refuse", ['note' => 'The paper says 30'])->assertOk()->assertJsonPath('status', 'refused');
        $this->postJson("/api/v1/exams/change-requests/$remove/approve")->assertOk();

        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('students.0.mark', null)
            ->assertJsonPath('students.1.mark', ['state' => 'scored', 'score' => 40, 'word' => null])
            ->assertJsonPath('students.2.mark.score', 30);
        $this->assertSame(['pending' => 0, 'approved' => 2, 'refused' => 1], [
            'pending' => count($this->getJson('/api/v1/exams/change-requests?status=pending')->json('data')),
            'approved' => count($this->getJson('/api/v1/exams/change-requests?status=approved')->json('data')),
            'refused' => count($this->getJson('/api/v1/exams/change-requests?status=refused')->json('data')),
        ]);
        $this->inSchool($this->school, function (): void {
            // Brian (+80 points) and removing Amina's 45.5 of 50 (−91 points) are both big.
            $this->assertSame(2, ActivityEntry::query()->where('action', 'marks.big_change')->count());
            // Fraud check (D163): the owner hears of both, with the points changed.
            $this->assertSame([['mark_change', 80], ['mark_change', 91]], FraudAlert::query()->orderBy('id')->get()
                ->map(fn (FraudAlert $a): array => [$a->kind, $a->details['points']])->all());
            $this->assertSame(1, ActivityEntry::query()->where('action', 'marks.change_refused')->count());
            $this->assertSame(2, Mark::query()->count());
        });
    }

    public function test_changes_are_asked_only_after_publishing(): void
    {
        $this->ask('Amina', ['score' => 48])->assertJsonPath('errors.exam.0', 'These results are not published. Change the marks in the mark sheet.');
    }

    public function test_an_archived_year_cannot_be_changed_by_a_request(): void
    {
        $this->publishCat();
        $pending = $this->ask('Amina', ['score' => 48])->assertCreated()->json('id');
        $this->inSchool($this->school, fn () => AcademicYear::query()->update(['archived_at' => now()]));

        $archived = 'This school year is archived. You can look, not change.';
        $this->ask('Chebet', ['score' => 31])->assertJsonPath('errors.exam.0', $archived);
        $this->postJson("/api/v1/exams/change-requests/$pending/approve")->assertJsonPath('errors.exam.0', $archived);
        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('students.0.mark.score', 45.5);
    }

    public function test_the_exam_timetable_and_admit_cards(): void
    {
        $exam = $this->exams['CAT 1']['id'];
        $maths = $this->sheetId('CAT 1', 'Mathematics');
        $english = $this->sheetId('CAT 1', 'English');
        $french = $this->sheetId('CAT 1', 'French');
        $at = fn (string $id, array $data) => $this->patchJson("/api/v1/exams/$exam/subjects/$id", $data);

        $at($maths, ['sits_on' => '2026-10-05', 'starts_at' => '08:00', 'ends_at' => '09:30'])->assertOk();
        $at($english, ['sits_on' => '2026-10-05', 'starts_at' => '09:00', 'ends_at' => '10:00'])->assertOk();
        $timetable = $at($french, ['sits_on' => '2026-10-06', 'starts_at' => '08:00', 'ends_at' => '09:00'])->assertOk()->json('groups.0.timetable');
        // Maths and English overlap on 5 October (9:00–9:30).
        $this->assertSame([['Mathematics', true], ['English', true], ['French', false]], array_map(fn (array $r): array => [$r['subject'], $r['clash']], $timetable));

        $at($maths, ['sits_on' => '2027-01-10'])->assertJsonPath('errors.sits_on.0', 'The day must be inside the exam days.');
        $at($maths, ['sits_on' => null, 'starts_at' => '08:00', 'ends_at' => '09:00'])->assertJsonPath('errors.sits_on.0', 'Choose the day first.');
        $at($maths, ['sits_on' => '2026-10-05', 'starts_at' => '08:00'])->assertJsonPath('errors.ends_at.0', 'Give the start and the end time, or neither.');
        $at($maths, ['sits_on' => '2026-10-05', 'starts_at' => '10:00', 'ends_at' => '09:00'])->assertJsonPath('errors.ends_at.0', 'The end time must be after the start time.');
        $at($maths, ['starts_at' => '8 am'])->assertJsonValidationErrors('starts_at');
        // Marks are entered out of 50: the maximum cannot change any more.
        $at($maths, ['max_marks' => 100])->assertJsonPath('errors.max_marks.0', 'Marks are already entered out of 50. The maximum cannot change now.');
        $at($maths, ['max_marks' => 50])->assertOk();

        $cards = $this->getJson("/api/v1/exams/$exam/admit-cards?section=$this->sectionA")->assertOk();
        $this->assertSame(['Amina Otieno', 'Brian Otieno', 'Chebet Otieno'], array_column($cards->json('students'), 'name'));
        $this->assertSame(['Mathematics', 'English', 'French'], array_column($cards->json('timetable'), 'subject'));

        // Only the exams office prints them; another school never sees them.
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->getJson("/api/v1/exams/$exam/admit-cards?section=$this->sectionA")->assertForbidden();
        $this->switchTo($this->withRole($this->makeSchool(), DefaultRoles::OWNER))->fromApp();
        $this->getJson("/api/v1/exams/$exam/admit-cards?section=$this->sectionA")->assertNotFound();
        $this->getJson('/api/v1/exams/change-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->inSchool($this->school, fn () => $this->assertSame('open', Exam::query()->where('ulid', $exam)->value('status')));
    }
}
