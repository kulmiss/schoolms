<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Fees\FeeLock;
use App\Models\ActivityEntry;
use App\Models\School;
use App\Schools\SchoolDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\ReportCards;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class ReportCardsTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // The same marks as the results test: Amina 67.77 (C), Brian 66 (C, fails Maths), Chebet 70 (B).
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['state' => 'excused']])->assertOk();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60], 'Chebet' => ['score' => 70]])->assertOk();
        $this->save('End of term', 'English', ['Amina' => ['score' => 70], 'Brian' => ['score' => 90]])->assertOk();
        $this->save('End of term', 'French', ['Amina' => ['score' => 50]])->assertOk();
    }

    private function publishAll(): void
    {
        foreach ($this->exams as $exam) {
            $this->patchJson("/api/v1/exams/{$exam['id']}", ['status' => 'closed'])->assertOk();
            $this->postJson("/api/v1/exams/{$exam['id']}/publish")->assertOk();
        }
    }

    private function cards(string $action = '', string $method = 'get', ?string $section = null): TestResponse
    {
        $query = ['section' => $section ?? $this->sectionA, 'term' => $this->term];

        return $method === 'get'
            ? $this->getJson('/api/v1/exams/report-cards'.($action === '' ? '' : "/$action").'?'.http_build_query($query))
            : $this->postJson("/api/v1/exams/report-cards/$action", $query);
    }

    public function test_cards_are_prepared_once_every_exam_is_published_with_suggested_comments(): void
    {
        $this->cards('prepare', 'post')->assertJsonPath('errors.exams.0', 'Publish these exams first: CAT 1, End of term.');
        $this->publishAll();

        $cards = collect($this->cards('prepare', 'post')->assertOk()->assertJsonPath('counts', ['draft' => 3, 'approved' => 0, 'published' => 0])
            ->assertJsonPath('period', 'Term 1 · 2026/2027')->json('cards'))->keyBy('student.name');
        $this->assertSame([67.77, 'C', 2], [$cards['Amina Otieno']['average'], $cards['Amina Otieno']['grade'], $cards['Amina Otieno']['rank']]);
        $this->assertSame('Amina has done good work and can reach higher. Strongest subject: Mathematics. Can improve most in French.',
            $cards['Amina Otieno']['teacher_comment']);
        // Brian fails Maths (42%): the comment asks for help there.
        $this->assertSame('Brian has done good work and can reach higher. Strongest subject: English. Needs extra help in Mathematics.',
            $cards['Brian Otieno']['teacher_comment']);
        $this->assertSame('Chebet has done very good work.', $cards['Chebet Otieno']['teacher_comment']);

        // Preparing again keeps the cards (and changed comments).
        $this->patchJson("/api/v1/exams/report-cards/{$cards['Amina Otieno']['id']}", ['teacher_comment' => 'A very good term.'])->assertOk();
        $again = collect($this->cards('prepare', 'post')->assertOk()->json('cards'))->keyBy('student.name');
        $this->assertSame('A very good term.', $again['Amina Otieno']['teacher_comment']);
        $this->inSchool($this->school, fn () => $this->assertSame(3, ReportCard::query()->count()));
    }

    public function test_the_class_teacher_comments_and_the_principal_approves_and_publishes(): void
    {
        $this->publishAll();
        $id = collect($this->cards('prepare', 'post')->json('cards'))->firstWhere('student.name', 'Amina Otieno')['id'];

        // Not the class teacher yet: may look, not comment.
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->cards()->assertOk()->assertJsonPath('may', ['comment' => false, 'decide' => false]);
        $this->patchJson("/api/v1/exams/report-cards/$id", ['teacher_comment' => 'Hi'])->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->putJson("/api/v1/academic/sections/$this->sectionA", ['name' => 'A', 'class_teacher' => $this->membership($this->mathsTeacher)])->assertOk();
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->cards()->assertJsonPath('may', ['comment' => true, 'decide' => false]);
        $this->patchJson("/api/v1/exams/report-cards/$id", ['teacher_comment' => '  Works hard.  '])->assertOk()->assertJsonPath('teacher_comment', 'Works hard.');
        $this->patchJson("/api/v1/exams/report-cards/$id", ['principal_comment' => 'Good'])->assertForbidden();
        $this->cards('approve', 'post')->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->patchJson("/api/v1/exams/report-cards/$id", ['principal_comment' => 'Keep going.'])->assertOk();
        $this->cards('publish', 'post')->assertJsonPath('errors.cards.0', 'Approve every report card first.');
        $this->cards('approve', 'post')->assertOk()->assertJsonPath('counts', ['draft' => 0, 'approved' => 3, 'published' => 0]);

        // Approved: comments are frozen until the principal opens them again.
        $this->patchJson("/api/v1/exams/report-cards/$id", ['principal_comment' => 'Later'])
            ->assertJsonPath('errors.card.0', 'This report card is approved. Ask the principal to open it again.');
        $this->cards('reopen', 'post')->assertOk()->assertJsonPath('counts.draft', 3);
        $this->cards('approve', 'post')->assertOk();
        $this->cards('publish', 'post')->assertOk()->assertJsonPath('counts', ['draft' => 0, 'approved' => 0, 'published' => 3]);

        $this->inSchool($this->school, function () use ($id): void {
            $card = ReportCard::query()->where('ulid', $id)->sole();
            $this->assertSame('Works hard.', $card->snapshot['teacher_comment'] ?? null);
            $this->assertSame('Keep going.', $card->snapshot['principal_comment'] ?? null);
            $this->assertNotNull($card->published_at);
            $this->assertNull($card->parents_told_at, 'No parent with an account to tell.');
            $this->assertSame(['report_cards.prepared', 'report_cards.approved', 'report_cards.reopened', 'report_cards.approved', 'report_cards.published'],
                ActivityEntry::query()->where('action', 'like', 'report_cards.%')->orderBy('id')->pluck('action')->all());
        });
    }

    public function test_an_approved_card_keeps_its_numbers_after_a_mark_change(): void
    {
        $this->publishAll();
        $this->cards('prepare', 'post')->assertOk();
        $this->cards('approve', 'post')->assertOk();

        // The principal approves a change to Amina's French (50 → 90).
        $request = $this->postJson('/api/v1/exams/change-requests', ['sheet' => $this->sheetId('End of term', 'French'), 'section' => $this->sectionA,
            'student' => $this->students['Amina'], 'state' => 'scored', 'score' => 90, 'reason' => 'Wrong page added'])->assertCreated()->json('id');
        $this->postJson("/api/v1/exams/change-requests/$request/approve")->assertOk();

        // Results change; the approved card does not (open it again to show the new numbers).
        $live = collect($this->getJson("/api/v1/exams/results?section=$this->sectionA&term=$this->term")->json('rows'))->firstWhere('student.name', 'Amina Otieno');
        $this->assertEquals(81.1, $live['average']);
        $this->assertEquals(67.77, collect($this->cards()->json('cards'))->firstWhere('student.name', 'Amina Otieno')['average']);
        $this->cards('reopen', 'post')->assertOk();
        $this->assertEquals(81.1, collect($this->cards()->json('cards'))->firstWhere('student.name', 'Amina Otieno')['average']);
    }

    public function test_the_pdf_shows_the_card_in_the_school_template(): void
    {
        $this->publishAll();
        $cards = $this->cards('prepare', 'post')->json('cards');
        $this->cards('pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $one = $this->get('/api/v1/exams/report-cards/pdf?'.http_build_query(['section' => $this->sectionA, 'term' => $this->term, 'card' => $cards[0]['id']]));
        $one->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $one->getContent());
        $this->assertStringContainsString('amina-otieno-term-1-2026-2027.pdf', (string) $one->headers->get('Content-Disposition'));
        $this->get('/api/v1/exams/report-cards/pdf?'.http_build_query(['section' => $this->sectionA, 'term' => $this->term, 'card' => '01xxxxxxxxxxxxxxxxxxxxxxxx']))->assertNotFound();

        // What the page says (the PDF is made from this HTML).
        foreach (['classic', 'modern', 'compact'] as $template) {
            $this->putJson('/api/v1/exams/settings', ['report_template' => $template, 'show_rank' => $template !== 'compact'])->assertOk();
            $html = $this->inSchool($this->school, function () use ($cards, $template): string {
                $card = ReportCard::query()->where('ulid', $cards[0]['id'])->sole();
                $school = School::query()->findOrFail($this->school->id);

                return view('exams::report-cards.card', ['c' => app(ReportCards::class)->content($card), 'template' => $template,
                    'dates' => fn (string $iso): string => SchoolDates::day($school, $iso)])->render();
            });
            $this->assertStringContainsString('Amina Otieno', $html);
            $this->assertStringContainsString('Term 1 · 2026/2027', $html);
            $this->assertStringContainsString('CAT 1 (30%)', $html);
            $this->assertStringContainsString('83.3', $html);
            $this->assertStringContainsString('67.77%', $html);
            $template === 'compact'
                ? $this->assertStringNotContainsString('Position', $html)
                : $this->assertStringContainsString('2 of 3', $html);
        }
        $this->putJson('/api/v1/exams/settings', ['report_template' => 'fancy'])->assertJsonValidationErrors('report_template');
        $this->putJson('/api/v1/exams/settings', ['paper' => 'A3'])->assertJsonValidationErrors('paper');
    }

    public function test_cards_are_held_while_fees_are_owed(): void
    {
        $this->publishAll();
        $this->cards('prepare', 'post')->assertOk();
        $brian = $this->inSchool($this->school, fn () => (int) Student::query()->where('ulid', $this->students['Brian'])->value('id'));
        $this->app->instance(FeeLock::class, new class($brian) implements FeeLock
        {
            public function __construct(private readonly int $locked) {}

            public function isLocked(School $school, int $studentId): bool
            {
                return $studentId === $this->locked;
            }

            public function lockedMany(School $school, array $studentIds): array
            {
                return array_combine($studentIds, array_map(fn (int $id): bool => $id === $this->locked, $studentIds));
            }
        });

        $held = collect($this->cards()->json('cards'))->mapWithKeys(fn (array $c): array => [$c['student']['name'] => $c['held']])->all();
        $this->assertSame(['Amina Otieno' => false, 'Brian Otieno' => true, 'Chebet Otieno' => false], $held);
    }

    public function test_who_sees_cards_and_the_archived_year(): void
    {
        $this->publishAll();
        $this->cards('prepare', 'post')->assertOk();
        // A teacher with no class there; a parent; another school.
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->cards()->assertNotFound();
        $this->cards('pdf')->assertNotFound();
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->cards()->assertForbidden();
        $this->switchTo($this->withRole($this->makeSchool(), DefaultRoles::OWNER))->fromApp();
        $this->cards()->assertNotFound();

        $this->switchTo($this->owner)->fromApp();
        $this->inSchool($this->school, fn () => AcademicYear::query()->update(['archived_at' => now()]));
        $this->cards('approve', 'post')->assertJsonPath('errors.year.0', 'This school year is archived. You can look, not change.');
        $this->cards()->assertOk()->assertJsonPath('archived', true);
    }

    public function test_one_service_never_mixes_two_schools(): void
    {
        $this->publishAll();
        $ours = $this->cards('prepare', 'post')->json('cards.0.id');
        $other = $this->makeSchool(['name' => 'Other Academy']);
        $theirs = $this->inSchool($other, fn () => ReportCard::factory()->create()->ulid);

        // The same object, as in a queue worker that serves many schools.
        $cards = app(ReportCards::class);
        $name = fn (School $school, string $id): string => $this->inSchool($school,
            fn () => $cards->content(ReportCard::query()->where('ulid', $id)->sole())['school']['name']);
        $this->assertSame($this->school->name, $name($this->school, $ours));
        $this->assertSame('Other Academy', $name($other, $theirs));
    }

    public function test_a_year_card_needs_every_exam_of_the_year_published(): void
    {
        $query = ['section' => $this->sectionA, 'year' => $this->year];
        $this->postJson('/api/v1/exams/report-cards/prepare', $query)->assertJsonPath('errors.exams.0', 'Publish these exams first: CAT 1, End of term.');
        $this->publishAll();
        $this->postJson('/api/v1/exams/report-cards/prepare', $query)->assertOk()->assertJsonPath('period', 'School year 2026/2027')
            ->assertJsonPath('counts.draft', 3);
        // A term card and a year card for the same student are separate.
        $this->cards('prepare', 'post')->assertOk();
        $this->inSchool($this->school, fn () => $this->assertSame(6, ReportCard::query()->count()));
    }
}
