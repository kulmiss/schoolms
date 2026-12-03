<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** Parents hear when results and report cards of their own children are published (Phase 6). */
final class NoticesTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    private User $aminasMother;

    private User $dawitsFather;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 45.5], 'Brian' => ['state' => 'absent'], 'Chebet' => ['state' => 'excused']])->assertOk();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60], 'Chebet' => ['score' => 70]])->assertOk();
        // Dawit (Grade 1 B) has a mark in CAT 1 only.
        $this->save('CAT 1', 'Mathematics', ['Dawit' => ['score' => 35]], section: $this->sectionB)->assertOk();
        $this->aminasMother = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->dawitsFather = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->inSchool($this->school, function (): void {
            foreach (['Amina' => $this->aminasMother, 'Dawit' => $this->dawitsFather] as $name => $parent) {
                StudentGuardian::factory()->create(['student_id' => Student::query()->where('ulid', $this->students[$name])->value('id'),
                    'guardian_id' => Guardian::factory()->create(['user_id' => $parent->id])->id]);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function told(User $parent): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $parent->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): string => "$n->type | $n->title | $n->body")->all());
    }

    public function test_parents_hear_about_results_and_report_cards_of_their_own_children(): void
    {
        $exam = $this->exams['End of term']['id'];
        $this->patchJson("/api/v1/exams/$exam", ['status' => 'closed'])->assertOk();
        $this->assertSame([], $this->told($this->aminasMother), 'Closing is not publishing.');
        $this->postJson("/api/v1/exams/$exam/publish")->assertOk();

        $this->assertSame(['exams.results | Results ready: Amina Otieno | The End of term results of Amina Otieno are ready.'], $this->told($this->aminasMother));
        // Dawit has no mark in it.
        $this->assertSame([], $this->told($this->dawitsFather));

        $cat = $this->exams['CAT 1']['id'];
        $this->patchJson("/api/v1/exams/$cat", ['status' => 'closed'])->assertOk();
        $this->postJson("/api/v1/exams/$cat/publish")->assertOk();
        $this->assertSame(['exams.results | Results ready: Dawit Otieno | The CAT 1 results of Dawit Otieno are ready.'], $this->told($this->dawitsFather));
        $query = ['section' => $this->sectionA, 'term' => $this->term];
        $this->postJson('/api/v1/exams/report-cards/prepare', $query)->assertOk();
        $this->postJson('/api/v1/exams/report-cards/approve', $query)->assertOk();
        $this->assertCount(2, $this->told($this->aminasMother), 'Approving is not publishing.');
        $this->postJson('/api/v1/exams/report-cards/publish', $query)->assertOk();

        $this->assertSame('exams.report_card | Report card ready: Amina Otieno | The report card of Amina Otieno for Term 1 (2026/2027) is ready.',
            $this->told($this->aminasMother)[2]);
        // Grade 1 B's cards are not published.
        $this->assertCount(1, $this->told($this->dawitsFather));
        $toldAt = $this->inSchool($this->school, fn (): array => ReportCard::query()->with('student')->get()
            ->mapWithKeys(fn (ReportCard $c): array => [(string) $c->student?->first_name => $c->parents_told_at !== null])->sortKeys()->all());
        $this->assertSame(['Amina' => true, 'Brian' => false, 'Chebet' => false], $toldAt);
    }
}
