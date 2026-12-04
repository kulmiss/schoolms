<?php

declare(strict_types=1);

namespace Modules\Students\Tests;

use App\Access\DefaultRoles;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The students box of the dashboard: placed now, joined and left in 30 days, placed at each month end. */
final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // 20 October 2026 in Nairobi.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
    }

    private function add(string $name, string $admitted, ?string $section): string
    {
        return (string) $this->postJson('/api/v1/students', ['first_name' => $name, 'last_name' => 'Test', 'gender' => 'female',
            'date_of_birth' => '2019-03-02', 'admitted_on' => $admitted] + ($section === null ? [] : ['section' => $section]))->assertCreated()->json('id');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function box(): ?array
    {
        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'))->firstWhere('key', 'students.enrolment');
    }

    public function test_students_placed_joined_and_left(): void
    {
        $section = (string) $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->json('sections.0.id');
        $this->add('Amina', '2026-09-01', $section);
        $this->add('Brian', '2026-10-05', $section);
        $leaving = $this->add('Chebet', '2026-09-01', $section);
        $this->add('Dalia', '2026-10-06', null);
        $archived = $this->add('Eli', '2026-09-01', $section);
        $this->postJson("/api/v1/students/$leaving/leave", ['left_on' => '2026-10-10', 'reason' => 'Moved'])->assertOk();
        $this->deleteJson("/api/v1/students/$archived")->assertSuccessful();

        $box = $this->box();
        $this->assertNotNull($box);
        // Now: Amina and Brian (Chebet left, Dalia has no class, Eli is in the recycle bin).
        // Joined in 30 days (from 21 Sep): Brian and Dalia. Left: Chebet.
        $this->assertSame([2, 2, 1], array_column($box['items'], 'value'));
        $this->assertSame(['students.dash.now', 'students.dash.joined', 'students.dash.left'], array_column($box['items'], 'label'));
        $chart = $box['chart'];
        $this->assertSame(['2025-11', '2026-10'], [$chart['labels'][0], $chart['labels'][11]]);
        // Before the school year (from 1 Sep): no value. End of September: Amina and Chebet; October (today): Amina and Brian.
        $this->assertSame([null, null, null, null, null, null, null, null, null, null, 2, 2], $chart['series'][0]['values']);

        // The student list report: placed students only, class by class, then by name.
        $list = $this->getJson('/api/v1/reports/students.list')->assertOk();
        $this->assertSame('2026/2027', $list->json('subtitle'));
        $this->assertSame([['Amina Test', 'Female', 'Grade 1 A', '01/09/2026', 'Active'], ['Brian Test', 'Female', 'Grade 1 A', '05/10/2026', 'Active']],
            array_map(fn (array $r): array => array_slice($r, 1), $list->json('rows')));
        $this->assertSame(['Total', '2 students', '–', '–', '–', '–'], $list->json('totals'));
        $this->getJson('/api/v1/reports/students.list?section='.$section)->assertOk()->assertJsonCount(2, 'rows');

        // Teachers do not see the whole school's numbers.
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertNull($this->box());
        $this->getJson('/api/v1/reports/students.list')->assertNotFound();
        $this->switchTo($this->withRole($this->school, DefaultRoles::REGISTRAR))->fromApp();
        $this->assertNotNull($this->box());
    }
}
