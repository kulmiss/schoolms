<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** The attendance card on the parent portal: today's mark and the last 30 days (Phase 6 step 5). */
final class PortalCardTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $parent;

    private string $section;

    /** @var array<string, string> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 8 September 2026, 10:00 in Nairobi.
        $this->travelTo(CarbonImmutable::parse('2026-09-08 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'week_start' => 1, 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->actingAs($this->owner)->fromApp();
        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->section = (string) $class['sections'][0]['id'];

        foreach (['Amina', 'Brian'] as $name) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', ['first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female',
                'date_of_birth' => '2019-03-02', 'admitted_on' => '2026-09-01', 'section' => $this->section])->assertCreated()->json('id');
        }

        $this->inSchool($this->school, fn () => StudentGuardian::factory()->create([
            'student_id' => Student::query()->where('ulid', $this->students['Amina'])->value('id'),
            'guardian_id' => Guardian::factory()->create(['user_id' => $this->parent->id])->id,
        ]));
    }

    /**
     * @param  array<string, string>  $marks
     */
    private function save(string $date, array $marks): void
    {
        $this->switchTo($this->owner)->fromApp();
        $statuses = collect($this->getJson('/api/v1/attendance/statuses')->assertOk()->json('data'))->mapWithKeys(fn (array $s): array => [$s['key'] => $s['id']]);
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => $date,
            'marks' => array_map(fn (string $n, string $k): array => ['student' => $this->students[$n], 'status' => $statuses[$k]], array_keys($marks), $marks)])
            ->assertOk();
    }

    /**
     * @return list<array<string, string>>|null
     */
    private function lines(): ?array
    {
        $this->switchTo($this->parent)->fromApp();

        return collect($this->getJson('/api/v1/portal/children/'.$this->students['Amina'])->assertOk()->json('cards'))
            ->firstWhere('key', 'attendance.child')['lines'] ?? null;
    }

    public function test_today_and_the_last_30_days(): void
    {
        $this->assertSame(['label' => 'attendance.portal.today', 'value_key' => 'attendance.portal.notYet', 'tone' => 'muted'], $this->lines()[0] ?? null);

        $this->save('2026-09-07', ['Amina' => 'late', 'Brian' => 'present']);
        $this->save('2026-09-08', ['Amina' => 'absent', 'Brian' => 'present']);
        $this->assertSame([
            ['label' => 'attendance.portal.today', 'value' => 'Absent', 'tone' => 'bad'],
            ['label' => 'attendance.portal.absent30', 'value' => '1', 'tone' => 'bad'],
            ['label' => 'attendance.portal.late30', 'value' => '1', 'tone' => 'bad'],
        ], $this->lines());

        // Saturday: no school.
        $this->travelTo(CarbonImmutable::parse('2026-09-12 10:00:00', 'Africa/Nairobi'));
        $this->assertSame(['label' => 'attendance.portal.today', 'value_key' => 'attendance.portal.noSchool', 'tone' => 'muted'], $this->lines()[0] ?? null);
    }

    public function test_a_month_of_attendance_for_own_children_only(): void
    {
        $this->save('2026-09-07', ['Amina' => 'late', 'Brian' => 'present']);
        $this->save('2026-09-08', ['Amina' => 'absent', 'Brian' => 'present']);
        $this->switchTo($this->parent)->fromApp();
        $month = $this->getJson('/api/v1/attendance/portal/'.$this->students['Amina'].'?month=2026-09')->assertOk()->json();
        $this->assertSame([['2026-09-07', 'late'], ['2026-09-08', 'absent']], array_map(fn (array $d): array => [$d['date'], $d['kind']], $month['days']));
        $this->assertSame([1, 1], [$month['totals']['absent'], $month['totals']['late']]);
        $this->getJson('/api/v1/attendance/portal/'.$this->students['Amina'].'?month=2026-10')->assertOk()->assertJsonPath('days', []);
        $this->getJson('/api/v1/attendance/portal/'.$this->students['Brian'])->assertNotFound();
    }
}
