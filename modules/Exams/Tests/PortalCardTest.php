<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Fees\FeeLock;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** The results card on the parent portal: latest published results; position only when allowed (D137). */
final class PortalCardTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 80], 'Brian' => ['score' => 60], 'Chebet' => ['score' => 70]])->assertOk();
        $this->save('End of term', 'English', ['Amina' => ['score' => 70], 'Brian' => ['score' => 90]])->assertOk();
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->inSchool($this->school, fn () => StudentGuardian::factory()->create([
            'student_id' => Student::query()->where('ulid', $this->students['Amina'])->value('id'),
            'guardian_id' => Guardian::factory()->create(['user_id' => $this->parent->id])->id,
        ]));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function card(): ?array
    {
        $this->switchTo($this->parent)->fromApp();

        return collect($this->getJson('/api/v1/portal/children/'.$this->students['Amina'])->assertOk()->json('cards'))->firstWhere('key', 'exams.child');
    }

    private function publish(string $exam): void
    {
        $this->switchTo($this->owner)->fromApp();
        $id = $this->exams[$exam]['id'];
        $this->patchJson("/api/v1/exams/$id", ['status' => 'closed'])->assertOk();
        $this->postJson("/api/v1/exams/$id/publish")->assertOk();
    }

    public function test_latest_published_results_and_the_position_only_when_allowed(): void
    {
        $this->assertSame([['label' => 'exams.portal.latest', 'value_key' => 'exams.portal.none', 'tone' => 'muted']], $this->card()['lines'] ?? null);

        $this->publish('End of term');
        // Amina: Mathematics 80, English 70 (French not marked): average 75.
        $lines = $this->card()['lines'] ?? [];
        $this->assertSame(['label' => 'exams.portal.latest', 'value' => 'End of term'], $lines[0]);
        $this->assertSame('exams.portal.average', $lines[1]['label']);
        $this->assertStringStartsWith('75.0% · ', $lines[1]['value']);
        $this->assertCount(2, $lines, 'No position for parents at first.');

        $this->switchTo($this->owner)->fromApp();
        $this->putJson('/api/v1/exams/settings', ['parents_see_rank' => true])->assertOk()->assertJsonPath('parents_see_rank', true);
        $this->assertSame(['label' => 'exams.portal.position', 'value' => '1'], ($this->card()['lines'] ?? [])[2] ?? null);
    }

    public function test_held_while_fees_are_owed(): void
    {
        $this->publish('End of term');
        $this->app->instance(FeeLock::class, new class implements FeeLock
        {
            public function isLocked(School $school, int $studentId): bool
            {
                return true;
            }

            public function lockedMany(School $school, array $studentIds): array
            {
                return array_fill_keys($studentIds, true);
            }
        });

        $card = $this->card();
        $this->assertSame('exams.portal.held', $card['note'] ?? null);
        $this->assertSame([['label' => 'exams.portal.latest', 'value' => 'End of term']], $card['lines'] ?? null);
    }

    public function test_the_results_page_and_report_cards(): void
    {
        $this->publish('End of term');
        $this->switchTo($this->parent)->fromApp();
        $page = $this->getJson('/api/v1/exams/portal/'.$this->students['Amina'])->assertOk()->json();
        $this->assertFalse($page['held']);
        $this->assertSame(['End of term', 75, null], [$page['exams'][0]['name'], $page['exams'][0]['average'], $page['exams'][0]['rank']]);
        $this->assertSame([['English', 70], ['Mathematics', 80]], array_map(fn (array $s): array => [$s['name'], $s['percent']],
            array_values(array_filter($page['exams'][0]['subjects'], fn (array $s): bool => $s['percent'] !== null))));
        $this->assertSame([], $page['report_cards']);
        $this->getJson('/api/v1/exams/portal/'.$this->students['Brian'])->assertNotFound();

        // Publish the term's report cards: the parent opens the PDF.
        $this->publish('CAT 1');
        $this->switchTo($this->owner)->fromApp();
        $query = ['section' => $this->sectionA, 'term' => $this->term];
        $this->postJson('/api/v1/exams/report-cards/prepare', $query)->assertOk();
        $this->postJson('/api/v1/exams/report-cards/approve', $query)->assertOk();
        $this->postJson('/api/v1/exams/report-cards/publish', $query)->assertOk();
        $this->switchTo($this->parent)->fromApp();
        $card = $this->getJson('/api/v1/exams/portal/'.$this->students['Amina'])->json('report_cards.0');
        $this->assertSame('Term 1 · 2026/2027', $card['period']);
        $this->get('/api/v1/exams/portal/'.$this->students['Amina'].'/report-cards/'.$card['id'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Not through another child's address.
        $other = $this->inSchool($this->school, fn () => ReportCard::query()
            ->where('student_id', Student::query()->where('ulid', $this->students['Brian'])->value('id'))->value('ulid'));
        $this->get('/api/v1/exams/portal/'.$this->students['Amina'].'/report-cards/'.$other)->assertNotFound();
    }

    public function test_the_results_page_is_held_while_fees_are_owed(): void
    {
        $this->publish('End of term');
        $this->app->instance(FeeLock::class, new class implements FeeLock
        {
            public function isLocked(School $school, int $studentId): bool
            {
                return true;
            }

            public function lockedMany(School $school, array $studentIds): array
            {
                return array_fill_keys($studentIds, true);
            }
        });
        $this->switchTo($this->parent)->fromApp();
        $this->getJson('/api/v1/exams/portal/'.$this->students['Amina'])->assertOk()->assertExactJson(['held' => true, 'exams' => [], 'report_cards' => []]);
    }
}
