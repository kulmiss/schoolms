<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\Mark;
use Modules\Exams\Results;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Tests\TestCase;

final class MarksTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
    }

    public function test_teachers_see_only_the_sheets_they_teach_and_the_office_sees_all(): void
    {
        $exam = $this->exams['CAT 1']['id'];
        // 2 sections × 3 subjects; French counts only its takers.
        $all = $this->getJson("/api/v1/exams/$exam/sheets")->assertOk()->json('data');
        $this->assertCount(6, $all);
        $french = collect($all)->first(fn (array $s): bool => $s['subject']['name'] === 'French' && $s['section']['label'] === 'Grade 1 A');
        $this->assertSame(1, $french['students']);

        $this->switchTo($this->mathsTeacher)->fromApp();
        $mine = $this->getJson("/api/v1/exams/$exam/sheets")->assertOk()->json('data');
        $this->assertSame([['Mathematics', 'Grade 1 A', 3, 0]], array_map(fn (array $s): array => [$s['subject']['name'], $s['section']['label'], $s['students'], $s['entered']], $mine));
        $this->sheet('CAT 1', 'English')->assertNotFound();
        $this->sheet('CAT 1', 'Mathematics', $this->sectionB)->assertNotFound();

        $this->switchTo($this->otherTeacher)->fromApp();
        $this->assertSame([], $this->getJson("/api/v1/exams/$exam/sheets")->json('data'));
        $this->sheet('CAT 1', 'Mathematics')->assertNotFound();

        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->getJson("/api/v1/exams/$exam/sheets")->assertForbidden();
    }

    public function test_a_teacher_enters_marks_absent_and_excused(): void
    {
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->sheet('CAT 1', 'Mathematics')->assertOk()->assertJsonPath('max_marks', 50)->assertJsonPath('version', 0)
            ->assertJsonPath('locked', null)->assertJsonCount(3, 'students')->assertJsonPath('students.0.mark', null);

        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['state' => 'excused']], ['base_version' => 0])
            ->assertOk()->assertJsonPath('version', 1)
            ->assertJsonPath('students.0.mark', ['state' => 'scored', 'score' => 45.5, 'word' => null])
            ->assertJsonPath('students.1.mark.state', 'absent')->assertJsonPath('students.2.mark.state', 'excused');

        // Not entered yet = no mark; clearing a mark removes it.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => null], 'Chebet' => ['state' => 'excused']], ['base_version' => 1])
            ->assertOk()->assertJsonPath('version', 2)->assertJsonPath('students.1.mark', null);
        // The same marks again change nothing.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => '45.50'], 'Chebet' => ['state' => 'excused']], ['base_version' => 2])
            ->assertOk()->assertJsonPath('version', 2);

        $this->inSchool($this->school, function (): void {
            $this->assertSame(2, Mark::query()->count());
            $this->assertSame(2, ActivityEntry::query()->where('action', 'marks.saved')->count());
            $this->assertSame('CAT 1 · Mathematics · Grade 1 A', ActivityEntry::query()->where('action', 'marks.saved')->latest('id')->value('subject_label'));
        });
    }

    public function test_wrong_marks_are_refused(): void
    {
        $this->switchTo($this->mathsTeacher)->fromApp();
        $message = 'Marks must be from 0 to 50, with at most 2 decimals.';
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 50.5]])->assertJsonPath('errors.marks.0', $message);
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => -1]])->assertJsonPath('errors.marks.0', $message);
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 12.345]])->assertJsonPath('errors.marks.0', $message);
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => null]])->assertJsonPath('errors.marks.0', $message);
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['state' => 'sick']])->assertJsonValidationErrors('marks.0.state');
        // A student of section B, or one who left the list.
        $this->save('CAT 1', 'Mathematics', ['Dawit' => ['score' => 10]])->assertJsonPath('errors.marks.0', 'The class list has changed. Reload the page and try again.');
        // French: only Amina takes it.
        $this->switchTo($this->owner)->fromApp();
        $this->sheet('CAT 1', 'French')->assertOk()->assertJsonCount(1, 'students')->assertJsonPath('students.0.name', 'Amina Otieno');
        $this->save('CAT 1', 'French', ['Brian' => ['score' => 10]])->assertJsonPath('errors.marks.0', 'The class list has changed. Reload the page and try again.');
        $this->inSchool($this->school, fn () => $this->assertSame(0, Mark::query()->count()));
    }

    public function test_an_older_copy_is_refused_and_the_same_save_counts_once(): void
    {
        $id = (string) Str::uuid();
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 40]], ['base_version' => 0, 'client_id' => $id])->assertOk()->assertJsonPath('version', 1);
        // The phone sends it again (no answer the first time): nothing changes, no error.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 40]], ['base_version' => 0, 'client_id' => $id])->assertOk()->assertJsonPath('version', 1);

        // The office fixes Amina; the teacher's copy (version 1) is now old.
        $this->switchTo($this->owner)->fromApp();
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 42]], ['base_version' => 1])->assertOk()->assertJsonPath('version', 2);
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 30]], ['base_version' => 1])->assertStatus(409)
            ->assertJsonPath('message', 'Someone changed these marks after you opened them. Reload the page to see them.');
        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('students.0.mark.score', 42);
    }

    public function test_entry_follows_the_exam_status(): void
    {
        $marks = ['Amina' => ['score' => 40]];
        $this->setStatus('CAT 1', 'draft');
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('locked', 'draft')->assertJsonPath('locked_message', 'Marks entry is not open yet.');
        $this->save('CAT 1', 'Mathematics', $marks)->assertForbidden()->assertJsonPath('message', 'Marks entry is not open yet.');

        // Closed: only the exams office.
        $this->setStatus('CAT 1', 'closed');
        $this->save('CAT 1', 'Mathematics', $marks)->assertForbidden()->assertJsonPath('message', 'Marks entry is closed. Ask the exams office.');
        $this->switchTo($this->owner)->fromApp();
        $this->save('CAT 1', 'Mathematics', $marks)->assertOk();

        // Published: locked for everyone, also a late offline save.
        $this->setStatus('CAT 1', 'published');
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 41]], ['client_id' => (string) Str::uuid()])->assertStatus(423)
            ->assertJsonPath('message', 'Results are locked. Ask the principal.');
        $this->sheet('CAT 1', 'Mathematics')->assertJsonPath('locked', 'published')->assertJsonPath('students.0.mark.score', 40);
    }

    public function test_term_results_weigh_the_exams_and_rank_the_students(): void
    {
        // Maths: CAT 1 (30%, out of 50) and End of term (70%, out of 100).
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['state' => 'excused']])->assertOk();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60], 'Chebet' => ['score' => 70]])->assertOk();
        // English: only the end of term was entered; Chebet has no English mark yet.
        $this->save('End of term', 'English', ['Amina' => ['score' => 70], 'Brian' => ['score' => 90]])->assertOk();
        $this->save('End of term', 'French', ['Amina' => ['score' => 50]])->assertOk();

        $results = $this->getJson("/api/v1/exams/results?section=$this->sectionA&term=$this->term")->assertOk();
        $this->assertSame(['English', 'French', 'Mathematics'], array_column($results->json('subjects'), 'name'));
        $rows = collect($results->json('rows'))->keyBy('student.name');
        [$eng, $fre, $mat] = array_column($results->json('subjects'), 'id');

        // Amina, Maths: 45.5/50 = 91% × 30 + 80% × 70 = 83.3% → A.
        $this->assertEquals(['percent' => 83.3, 'grade' => 'A', 'pass' => true, 'word' => null], $rows['Amina Otieno']['cells'][$mat]);
        // Brian was absent (0%): 0 × 30 + 60 × 70 = 42% → E, a fail.
        $this->assertEquals(['percent' => 42, 'grade' => 'E', 'pass' => false, 'word' => null], $rows['Brian Otieno']['cells'][$mat]);
        // Chebet was excused: only the end of term counts = 70% → B.
        $this->assertEquals(['percent' => 70, 'grade' => 'B', 'pass' => true, 'word' => null], $rows['Chebet Otieno']['cells'][$mat]);
        $this->assertNull($rows['Chebet Otieno']['cells'][$eng]['percent']);
        $this->assertNull($rows['Brian Otieno']['cells'][$fre]['percent']);

        // Averages: Amina (83.3 + 70 + 50) / 3 = 67.77; Brian (42 + 90) / 2 = 66; Chebet 70.
        $this->assertEquals([67.77, 'C', 2, 0], [$rows['Amina Otieno']['average'], $rows['Amina Otieno']['grade'], $rows['Amina Otieno']['rank'], $rows['Amina Otieno']['failed']]);
        $this->assertEquals([66, 'C', 3, 1], [$rows['Brian Otieno']['average'], $rows['Brian Otieno']['grade'], $rows['Brian Otieno']['rank'], $rows['Brian Otieno']['failed']]);
        $this->assertEquals([70, 'B', 1, 0], [$rows['Chebet Otieno']['average'], $rows['Chebet Otieno']['grade'], $rows['Chebet Otieno']['rank'], $rows['Chebet Otieno']['failed']]);
        $results->assertJsonPath('ranked', 3)->assertJsonPath('words', false);

        // One exam alone: CAT 1 Maths only.
        $cat = $this->getJson("/api/v1/exams/results?section=$this->sectionA&exam={$this->exams['CAT 1']['id']}")->assertOk();
        $catRows = collect($cat->json('rows'))->keyBy('student.name');
        $this->assertEquals([91, 0, null], [$catRows['Amina Otieno']['average'], $catRows['Brian Otieno']['average'], $catRows['Chebet Otieno']['average']]);
        $this->assertEquals([1, 2, null], [$catRows['Amina Otieno']['rank'], $catRows['Brian Otieno']['rank'], $catRows['Chebet Otieno']['rank']]);
    }

    public function test_the_year_result_counts_the_terms_by_their_weights(): void
    {
        // Term 1 Maths: Amina 83.3% (as above), Brian 42%.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent']])->assertOk();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60]])->assertOk();
        // Term 2: one exam (100%); Amina 60%, Brian not entered.
        $term2 = (string) $this->postJson("/api/v1/academic/years/$this->year/terms", ['name' => 'Term 2', 'starts_on' => '2027-01-05', 'ends_on' => '2027-04-02'])->assertCreated()->json('id');
        $exam = $this->postJson('/api/v1/exams', ['term' => $term2, 'type' => $this->type, 'name' => 'Final', 'weight' => 100, 'classes' => [$this->classId]])->assertCreated()->json();
        $this->patchJson("/api/v1/exams/{$exam['id']}", ['status' => 'open'])->assertOk();
        $this->putJson('/api/v1/exams/marks', ['sheet' => collect($exam['groups'][0]['subjects'])->firstWhere('subject.name', 'Mathematics')['id'],
            'section' => $this->sectionA, 'marks' => [['student' => $this->students['Amina'], 'state' => 'scored', 'score' => 60]]])->assertOk();

        $year = $this->inSchool($this->school, fn () => app(Results::class)->year(
            AcademicYear::query()->where('ulid', $this->year)->firstOrFail(), Section::query()->with('schoolClass')->where('ulid', $this->sectionA)->firstOrFail()));
        $rows = collect($year['rows'])->keyBy('student.name');
        $maths = $this->subjects['MAT'];
        // Equal terms: (83.3 + 60) / 2 = 71.65 → B. Brian has only Term 1: 42 → E.
        $this->assertEquals(71.65, $rows['Amina Otieno']['cells'][$maths]['percent']);
        $this->assertSame('B', $rows['Amina Otieno']['cells'][$maths]['grade']);
        $this->assertEquals([$this->term => 83.3, $term2 => 60], $rows['Amina Otieno']['cells'][$maths]['terms']);
        $this->assertEquals(42, $rows['Brian Otieno']['cells'][$maths]['percent']);
        $this->assertSame(['Amina Otieno', 'Brian Otieno', 'Chebet Otieno'], array_column(array_column($year['rows'], 'student'), 'name'));

        // Term weights 30 / 70: 83.3 × 0.3 + 60 × 0.7 = 66.99 → C.
        $this->putJson("/api/v1/exams/years/$this->year/term-weights", ['weights' => [['term' => $this->term, 'weight' => 30], ['term' => $term2, 'weight' => 70]]])->assertOk();
        $year = $this->inSchool($this->school, fn () => app(Results::class)->year(
            AcademicYear::query()->where('ulid', $this->year)->firstOrFail(), Section::query()->with('schoolClass')->where('ulid', $this->sectionA)->firstOrFail()));
        $amina = collect($year['rows'])->firstWhere('student.name', 'Amina Otieno');
        $this->assertEquals([66.99, 'C'], [$amina['cells'][$maths]['percent'], $amina['cells'][$maths]['grade']]);
    }

    public function test_equal_averages_share_a_place(): void
    {
        $rows = Results::rank([['average' => 80.5], ['average' => 90.0], ['average' => 80.5], ['average' => null], ['average' => 70.0]]);
        $this->assertSame([2, 1, 2, null, 4], array_column($rows, 'rank'));
    }

    public function test_words_only_classes_pick_a_grade_and_have_no_average(): void
    {
        $kg = $this->postJson('/api/v1/academic/classes', ['name' => 'KG 1', 'level' => 'kg'])->assertCreated()->json();
        $this->putJson("/api/v1/academic/classes/{$kg['id']}/subjects", ['subjects' => [['subject' => $this->subjects['ENG'], 'is_elective' => false]]])->assertOk();
        $joy = (string) $this->postJson('/api/v1/students', ['first_name' => 'Joy', 'last_name' => 'Achieng', 'gender' => 'female', 'date_of_birth' => '2021-03-02',
            'admitted_on' => '2026-09-01', 'section' => $kg['sections'][0]['id']])->assertCreated()->json('id');
        $type = (string) $this->getJson('/api/v1/exams/setup')->json('types.0.id');
        $review = $this->postJson('/api/v1/exams', ['term' => $this->term, 'type' => $type, 'name' => 'Review', 'weight' => 100, 'classes' => [$kg['id']]])->json();
        $this->patchJson("/api/v1/exams/{$review['id']}", ['status' => 'open'])->assertOk();
        $put = fn (array $mark) => $this->putJson('/api/v1/exams/marks', ['sheet' => $review['groups'][0]['subjects'][0]['id'], 'section' => $kg['sections'][0]['id'],
            'marks' => [['student' => $joy] + $mark]]);

        $put(['state' => 'scored', 'word' => 'Super'])->assertJsonPath('errors.marks.0', 'Choose a grade from the list.');
        $put(['state' => 'scored', 'word' => 'Very good', 'score' => 99])->assertOk()
            ->assertJsonPath('scale.kind', 'words')->assertJsonPath('students.0.mark', ['state' => 'scored', 'score' => null, 'word' => 'Very good']);

        $results = $this->getJson("/api/v1/exams/results?section={$kg['sections'][0]['id']}&term=$this->term")->assertOk()->assertJsonPath('words', true);
        $results->assertJsonPath('rows.0.cells.'.$this->subjects['ENG'], ['percent' => null, 'grade' => 'Very good', 'pass' => true, 'word' => 'Very good'])
            ->assertJsonPath('rows.0.average', null)->assertJsonPath('rows.0.rank', null)->assertJsonPath('ranked', 0);
    }

    public function test_results_are_seen_by_the_office_and_the_section_teachers_only(): void
    {
        $url = "/api/v1/exams/results?section=$this->sectionA&term=$this->term";
        $this->assertSame(['Grade 1 A', 'Grade 1 B'], array_column($this->getJson('/api/v1/exams/setup')->json('sections'), 'label'));
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->getJson($url)->assertOk();
        $this->assertSame(['Grade 1 A'], array_column($this->getJson('/api/v1/exams/setup')->json('sections'), 'label'));
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->getJson($url)->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/exams/setup')->json('sections'));

        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/v1/exams/marks?'.http_build_query(['sheet' => $this->sheetId('CAT 1', 'Mathematics'), 'section' => $this->sectionA]))->assertNotFound();
        $this->putJson('/api/v1/exams/marks', ['sheet' => $this->sheetId('CAT 1', 'Mathematics'), 'section' => $this->sectionA, 'marks' => []])->assertNotFound();
    }
}
