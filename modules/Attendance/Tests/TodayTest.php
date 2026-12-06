<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TodayTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-09-08'; // Tuesday

    private School $school;

    private User $owner;

    private User $halima;

    private User $peter;

    private string $classA;

    private string $classB;

    private string $math;

    private string $english;

    /** @var array<string, string> */
    private array $periods = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 07:30:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool([
            'timezone' => 'Africa/Nairobi', 'weekend_days' => [0, 6], 'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->halima = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Halima Noor']));
        $this->peter = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Peter Otieno']));
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $this->math = (string) $this->postJson('/api/v1/academic/subjects', ['name' => 'Mathematics', 'code' => 'MATH'])->json('id');
        $this->english = (string) $this->postJson('/api/v1/academic/subjects', ['name' => 'English', 'code' => 'ENG'])->json('id');
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->putJson("/api/v1/academic/classes/{$class['id']}/subjects", ['subjects' => [
            ['subject' => $this->math, 'is_elective' => false], ['subject' => $this->english, 'is_elective' => false],
        ]])->assertOk();
        $this->classA = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->classA", ['name' => 'A', 'class_teacher' => $this->membership($this->halima)])->assertOk();
        $this->classB = (string) $this->postJson("/api/v1/academic/classes/{$class['id']}/sections", ['name' => 'B'])->assertCreated()->json('id');

        $bells = $this->postJson('/api/v1/timetable/bells', ['name' => 'Day', 'weekdays' => [1, 2, 3, 4, 5]])->assertCreated()->json('id');
        foreach ([['P1', '08:00', '08:40'], ['P2', '08:40', '09:20'], ['P3', '09:20', '10:00']] as [$name, $from, $to]) {
            $this->periods[$name] = (string) $this->postJson("/api/v1/timetable/bells/$bells/periods", ['name' => $name, 'starts_at' => $from, 'ends_at' => $to])->json('period');
        }
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    private function lesson(string $section, string $period, string $subject, User $teacher, int $weekday = 2): string
    {
        return (string) $this->postJson('/api/v1/timetable/entries', [
            'section' => $section, 'weekday' => $weekday, 'period' => $this->periods[$period], 'subject' => $subject, 'teacher' => $this->membership($teacher),
        ])->assertCreated()->json('id');
    }

    public function test_a_class_teacher_sees_the_class_to_take_and_when_it_is_done(): void
    {
        $this->switchTo($this->halima)->fromApp();
        $today = $this->getJson('/api/v1/attendance/today')->assertOk()
            ->assertJsonPath('date', self::TODAY)->assertJsonPath('mode', 'daily')->assertJsonPath('closed', null)
            ->assertJsonPath('classes.0.section.label', 'Grade 1 A')->assertJsonPath('classes.0.taken', ['done' => false, 'counts' => null]);
        $this->assertCount(1, $today->json('classes'));

        $present = collect($this->getJson('/api/v1/attendance/statuses')->json('data'))->firstWhere('key', 'present')['id'];
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->classA, 'date' => self::TODAY, 'marks' => []])->assertOk();
        $this->assertNotNull($present);

        $this->getJson('/api/v1/attendance/today')->assertJsonPath('classes.0.taken.done', true)
            ->assertJsonPath('classes.0.taken.counts', ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0]);

        // Peter is no class teacher: nothing to take.
        $this->switchTo($this->peter)->fromApp()->getJson('/api/v1/attendance/today')->assertJsonPath('classes', []);
    }

    public function test_lessons_show_cover_lessons_and_cancelled_ones_in_time_order(): void
    {
        $mine = $this->lesson($this->classA, 'P2', $this->math, $this->halima);
        $coveredForMe = $this->lesson($this->classB, 'P1', $this->math, $this->halima);
        $petersLesson = $this->lesson($this->classB, 'P3', $this->english, $this->peter);
        $cancelled = $this->lesson($this->classA, 'P3', $this->english, $this->halima);
        $this->lesson($this->classA, 'P1', $this->math, $this->halima, 3); // Wednesday: not today

        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $coveredForMe, 'date' => self::TODAY, 'substitute' => $this->membership($this->peter)])->assertSuccessful();
        // Halima's own 09:20 lesson does not take place, so she is free to cover Peter's.
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $cancelled, 'date' => self::TODAY, 'substitute' => null])->assertSuccessful();
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $petersLesson, 'date' => self::TODAY, 'substitute' => $this->membership($this->halima)])->assertSuccessful();
        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertOk();

        $this->switchTo($this->halima)->fromApp();
        $lessons = $this->getJson('/api/v1/attendance/today')->assertOk()->assertJsonPath('classes', [])->json('lessons');

        $this->assertSame(
            [[$coveredForMe, '08:00', 'covered', 'Peter Otieno', false], [$mine, '08:40', 'own', null, true], [$petersLesson, '09:20', 'covering', null, true], [$cancelled, '09:20', 'cancelled', null, false]],
            array_map(fn (array $l): array => [$l['id'], $l['starts_at'], $l['state'], $l['covered_by'], $l['attendance']], $lessons),
        );

        // Taking attendance in a lesson shows as done.
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->classA, 'date' => self::TODAY, 'lesson' => $mine, 'marks' => []])->assertOk();
        $taken = collect($this->getJson('/api/v1/attendance/today')->json('lessons'))->keyBy('id');
        $this->assertTrue($taken[$mine]['taken']['done']);
        $this->assertFalse($taken[$petersLesson]['taken']['done']);
    }

    public function test_daily_mode_lists_lessons_without_attendance_and_no_timetable_means_no_lessons(): void
    {
        $this->lesson($this->classA, 'P1', $this->math, $this->halima);
        $this->switchTo($this->halima)->fromApp();
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('lessons.0.attendance', false)->assertJsonPath('lessons.0.taken', null);

        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'timetable', false);
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('lessons', [])->assertJsonCount(1, 'classes');
    }

    public function test_closed_days_say_why(): void
    {
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Founders day', 'starts_on' => self::TODAY, 'ends_on' => self::TODAY])->assertCreated();
        $this->switchTo($this->halima)->fromApp()->getJson('/api/v1/attendance/today')
            ->assertJsonPath('closed', 'holiday')->assertJsonPath('holiday', 'Founders day')->assertJsonPath('classes', []);

        $this->travelTo(CarbonImmutable::parse('2026-09-12 09:00:00', 'Africa/Nairobi'));
        $this->switchTo($this->halima)->fromApp()->getJson('/api/v1/attendance/today')->assertJsonPath('closed', 'weekend');
    }

    public function test_a_branch_holiday_hides_only_that_branchs_classes(): void
    {
        $north = (string) $this->postJson('/api/v1/branches', ['name' => 'North campus', 'code' => 'NORTH'])->assertCreated()->json('id');
        $this->putJson("/api/v1/academic/sections/$this->classA", ['name' => 'A', 'branch' => $north, 'class_teacher' => $this->membership($this->halima)])->assertOk();
        $this->putJson("/api/v1/academic/sections/$this->classB", ['name' => 'B', 'class_teacher' => $this->membership($this->halima)])->assertOk();
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'North sports day', 'starts_on' => self::TODAY, 'ends_on' => self::TODAY, 'branch' => $north])->assertCreated();

        $this->switchTo($this->halima)->fromApp()->getJson('/api/v1/attendance/today')
            ->assertJsonPath('closed', null)->assertJsonCount(1, 'classes')->assertJsonPath('classes.0.section.label', 'Grade 1 B');
    }

    public function test_people_who_do_not_take_attendance_have_no_today_screen(): void
    {
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp()->getJson('/api/v1/attendance/today')->assertForbidden();
        $this->switchTo($this->withRole($this->school, DefaultRoles::ACCOUNTANT))->fromApp()->getJson('/api/v1/attendance/today')->assertForbidden();
    }
}
