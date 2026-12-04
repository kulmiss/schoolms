<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\Section;
use Modules\Exams\Tests\Concerns\ExamScenario;
use Tests\TestCase;

/** Results on the dashboard: the latest published exam, per class, subject and teacher (leaders) or own classes (teachers). */
final class DashboardTest extends TestCase
{
    use ExamScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // The other teacher is class teacher of section B (no one is given its subjects).
        $this->inSchool($this->school, fn () => Section::query()->where('ulid', $this->sectionB)->update([
            'class_teacher_id' => Membership::query()->where('user_id', $this->otherTeacher->id)->value('id'),
        ]));

        // CAT 1: Maths out of 50, English out of 100.
        $this->save('CAT 1', 'Mathematics', ['Amina' => ['score' => 40], 'Brian' => ['state' => 'absent'], 'Chebet' => ['score' => 30]])->assertOk();
        $this->save('CAT 1', 'English', ['Amina' => ['score' => 70], 'Brian' => ['score' => 90], 'Chebet' => ['state' => 'excused']])->assertOk();
        $this->save('CAT 1', 'Mathematics', ['Dawit' => ['score' => 25]], [], $this->sectionB)->assertOk();
        // Not published: never counted.
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 10]])->assertOk();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function insights(): array
    {
        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'))->firstWhere('key', 'core.insights')['rows'] ?? [];
    }

    public function test_insights_count_students_dropping_10_points_or_more(): void
    {
        $this->publish('CAT 1');
        $this->assertSame([], $this->insights(), 'Only one published exam: nothing to compare.');

        // End of term (all out of 100). CAT 1: Maths Amina 80%, Brian absent, Chebet 60%, Dawit (B) 50%; English Amina 70, Brian 90.
        $this->switchTo($this->owner)->fromApp();
        $this->save('End of term', 'Mathematics', ['Amina' => ['score' => 30], 'Brian' => ['score' => 5], 'Chebet' => ['score' => 55]])->assertOk();
        $this->save('End of term', 'Mathematics', ['Dawit' => ['score' => 40.01]], [], $this->sectionB)->assertOk();
        $this->save('End of term', 'English', ['Amina' => ['score' => 60], 'Brian' => ['score' => 80.01], 'Chebet' => ['score' => 10]])->assertOk();
        $this->publish('End of term');

        // Maths: Amina -50 (yes), Brian absent before (no), Chebet -5 (no), Dawit -9.99 (no).
        // English: Amina -10 exactly (yes), Brian -9.99 (no), Chebet excused before (no).
        $line = fn (int $count, string $subject): array => ['label' => 'exams.insight.dropping',
            'params' => ['count' => $count, 'subject' => $subject, 'exam' => 'End of term'], 'tone' => 'warn', 'link' => '/exams'];
        $this->assertSame([$line(1, 'English'), $line(1, 'Mathematics')], $this->insights());

        // The maths teacher: Maths in A only. The class teacher of B: nothing dropped there.
        $this->switchTo($this->mathsTeacher)->fromApp();
        $this->assertSame([$line(1, 'Mathematics, Grade 1 A')], $this->insights());
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->assertSame([], $this->insights());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function boxes(): array
    {
        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'))
            ->filter(fn (array $w): bool => str_starts_with($w['key'], 'exams.'))->keyBy('key')->all();
    }

    /**
     * @param  array<string, mixed>  $box
     * @return array{0: list<string>, 1: list<int|float|null>}
     */
    private function bars(array $box): array
    {
        return [$box['labels'], $box['series'][0]['values']];
    }

    private function publish(string $exam): void
    {
        $this->switchTo($this->owner)->fromApp();
        $id = $this->exams[$exam]['id'];
        $this->patchJson("/api/v1/exams/$id", ['status' => 'closed'])->assertOk();
        $this->postJson("/api/v1/exams/$id/publish")->assertOk();
    }

    public function test_results_of_the_latest_published_exam(): void
    {
        $this->assertSame([], $this->boxes(), 'Nothing published yet.');
        $this->publish('CAT 1');

        $boxes = $this->boxes();
        $this->assertSame(['exams.results', 'exams.subjects', 'exams.teachers'], array_keys($boxes));
        $this->assertSame('CAT 1', $boxes['exams.results']['subtitle']);
        // Marks as % of their maximum: Maths 80, 0 (Brian absent), 60, 50 (B); English 70, 90 (Chebet excused: left out).
        $this->assertSame([['Grade 1'], [58.3]], $this->bars($boxes['exams.results']));
        $this->assertSame([['English', 'Mathematics'], [80, 47.5]], $this->bars($boxes['exams.subjects']));
        // Maths teacher: Maths in A (80, 0, 60). Class teacher of B: B's Maths (50). English in A has no teacher.
        $names = $this->inSchool($this->school, fn () => [$this->mathsTeacher->name, $this->otherTeacher->name]);
        $expected = [$names[0] => 46.7, $names[1] => 50];
        ksort($expected, SORT_FLAG_CASE | SORT_STRING);
        $this->assertSame([array_keys($expected), array_values($expected)], $this->bars($boxes['exams.teachers']));

        // The exam results report: per section and subject, as the dashboard.
        $report = $this->getJson('/api/v1/reports/exams.results')->assertOk();
        $this->assertSame('CAT 1', $report->json('subtitle'));
        $this->assertSame([['Grade 1 A', 'English', '2', '80%'], ['Grade 1 A', 'Mathematics', '3', '46.7%'], ['Grade 1 B', 'Mathematics', '1', '50%']],
            $report->json('rows'));
        $this->assertSame(['Total', '–', '6', '58.3%'], $report->json('totals'));

        // Teachers: their own classes and subjects only, no school-wide boxes.
        $this->switchTo($this->mathsTeacher)->fromApp();
        $boxes = $this->boxes();
        $this->assertSame(['exams.results'], array_keys($boxes));
        $this->assertSame(['exams.dash.mine', [['Grade 1 A · Mathematics'], [46.7]]], [$boxes['exams.results']['title'], $this->bars($boxes['exams.results'])]);
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->assertSame([['Grade 1 B · Mathematics'], [50]], $this->bars($this->boxes()['exams.results']));

        // Parents see no results boxes on the dashboard (they have the portal).
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->assertSame([], $this->boxes());

        // A newer published exam takes over.
        $this->publish('End of term');
        $boxes = $this->boxes();
        $this->assertSame(['End of term', [['Grade 1'], [10]]], [$boxes['exams.results']['subtitle'], $this->bars($boxes['exams.results'])]);
    }
}
