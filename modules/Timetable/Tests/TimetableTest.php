<?php

declare(strict_types=1);

namespace Modules\Timetable\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Timetable\Models\Substitution;
use Tests\TestCase;

final class TimetableTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    /** @var array<string, string> */
    private array $sections = [];

    /** @var array<string, string> */
    private array $subjects = [];

    /** @var array<string, string> period name => id (Monday–Thursday schedule) */
    private array $periods = [];

    private string $fridayPeriod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool([
            'code' => 'HS', 'week_start' => 1, 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();

        foreach (['Mathematics' => 'MATH', 'English' => 'ENG', 'French' => 'FR', 'Arabic' => 'AR', 'Music' => 'MUS'] as $name => $code) {
            $this->subjects[$name] = (string) $this->postJson('/api/v1/academic/subjects', ['name' => $name, 'code' => $code])->assertCreated()->json('id');
        }

        foreach (['Grade 1', 'Grade 2'] as $name) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => 'primary'])->assertCreated()->json();
            $this->sections[$name.' A'] = (string) $class['sections'][0]['id'];
            $this->putJson("/api/v1/academic/classes/{$class['id']}/subjects", ['subjects' => [
                ['subject' => $this->subjects['Mathematics'], 'is_elective' => false, 'periods_per_week' => 2],
                ['subject' => $this->subjects['English'], 'is_elective' => false],
                ['subject' => $this->subjects['French'], 'is_elective' => true],
                ['subject' => $this->subjects['Arabic'], 'is_elective' => true],
            ]])->assertOk();
        }

        $week = $this->postJson('/api/v1/timetable/bells', ['name' => 'Normal day', 'weekdays' => [1, 2, 3, 4]])->assertCreated()->json('id');
        foreach ([['P1', '08:00', '08:40', false], ['Break', '08:40', '09:00', true], ['P2', '09:00', '09:40', false]] as [$name, $from, $to, $break]) {
            $this->periods[$name] = (string) $this->postJson("/api/v1/timetable/bells/$week/periods", ['name' => $name, 'starts_at' => $from, 'ends_at' => $to, 'is_break' => $break])
                ->assertCreated()->json('period');
        }

        $friday = $this->postJson('/api/v1/timetable/bells', ['name' => 'Short Friday', 'weekdays' => [5]])->assertCreated()->json('id');
        $this->fridayPeriod = (string) $this->postJson("/api/v1/timetable/bells/$friday/periods", ['name' => 'P1', 'starts_at' => '08:00', 'ends_at' => '08:30'])->json('period');
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function lesson(string $section, int $weekday, string $period, string $subject, ?User $teacher = null, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/timetable/entries', $extra + [
            'section' => $this->sections[$section], 'weekday' => $weekday, 'period' => $this->periods[$period] ?? $period,
            'subject' => $this->subjects[$subject], 'teacher' => $teacher === null ? null : $this->membership($teacher),
        ]);
    }

    public function test_bell_schedules_check_days_and_times(): void
    {
        $this->postJson('/api/v1/timetable/bells', ['name' => 'Weekend', 'weekdays' => [6]])->assertStatus(422)->assertJsonValidationErrors('weekdays');
        $this->postJson('/api/v1/timetable/bells', ['name' => 'Again', 'weekdays' => [1]])->assertStatus(422)->assertJsonValidationErrors('weekdays');

        $bells = $this->getJson('/api/v1/timetable/bells')->assertOk()->json('data');
        $id = $bells[0]['id'];
        $this->assertSame(['P1', 'Break', 'P2'], array_column($bells[0]['periods'], 'name'), 'Sorted by time.');

        $this->postJson("/api/v1/timetable/bells/$id/periods", ['name' => 'X', 'starts_at' => '08:30', 'ends_at' => '08:50'])->assertStatus(422)->assertJsonValidationErrors('starts_at');
        $this->postJson("/api/v1/timetable/bells/$id/periods", ['name' => 'X', 'starts_at' => '10:00', 'ends_at' => '09:50'])->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->postJson("/api/v1/timetable/bells/$id/periods", ['name' => 'X', 'starts_at' => '25:00', 'ends_at' => '26:00'])->assertStatus(422);
        $this->postJson("/api/v1/timetable/bells/$id/periods", ['name' => 'P3', 'starts_at' => '09:40', 'ends_at' => '10:20'])->assertCreated();

        // Teachers may look but not change.
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/timetable/bells')->assertOk();
        $this->postJson('/api/v1/timetable/bells', ['name' => 'X', 'weekdays' => [5]])->assertForbidden();
    }

    public function test_lessons_never_clash_and_warnings_explain_odd_choices(): void
    {
        $tigist = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->putJson('/api/v1/academic/teachers/'.$this->membership($tigist).'/assignments', ['assignments' => [['section' => $this->sections['Grade 1 A'], 'subject' => $this->subjects['Mathematics']]]])->assertOk();

        $this->lesson('Grade 1 A', 1, 'P1', 'Mathematics', $tigist)->assertCreated()->assertJsonPath('warnings', []);

        // The same teacher somewhere else at the same time.
        $this->lesson('Grade 2 A', 1, 'P1', 'Mathematics', $tigist)->assertStatus(422)->assertJsonValidationErrors('teacher');
        // The section already has a (non-elective) lesson then.
        $this->lesson('Grade 1 A', 1, 'P1', 'English')->assertStatus(422)->assertJsonValidationErrors('period');
        // A break, a period of another day, a weekend, a subject the class does not have.
        $this->lesson('Grade 1 A', 1, 'Break', 'English')->assertStatus(422)->assertJsonValidationErrors('period');
        $this->lesson('Grade 1 A', 1, $this->fridayPeriod, 'English')->assertStatus(422)->assertJsonValidationErrors('period');
        $this->lesson('Grade 1 A', 6, 'P1', 'English')->assertStatus(422)->assertJsonValidationErrors('weekday');
        $this->lesson('Grade 1 A', 2, 'P1', 'Music')->assertStatus(422)->assertJsonValidationErrors('subject');

        // Electives may run side by side (different groups of the class); not the same elective twice.
        $this->lesson('Grade 1 A', 2, 'P2', 'French')->assertCreated();
        $this->lesson('Grade 1 A', 2, 'P2', 'Arabic')->assertCreated();
        $this->lesson('Grade 1 A', 2, 'P2', 'French')->assertStatus(422);

        // Allowed, with warnings: a teacher who is not assigned; more lessons than planned.
        $this->lesson('Grade 2 A', 2, 'P1', 'English', $tigist)->assertCreated()->assertJsonCount(1, 'warnings');
        $this->lesson('Grade 1 A', 3, 'P1', 'Mathematics', $tigist)->assertCreated()->assertJsonPath('warnings', []);
        $this->lesson('Grade 1 A', 4, 'P1', 'Mathematics', $tigist)->assertCreated()->assertJsonCount(1, 'warnings');

        $grid = $this->getJson('/api/v1/timetable/sections/'.$this->sections['Grade 1 A'])->assertOk()->json();
        $this->assertSame([1, 2, 3, 4, 5], array_column($grid['days'], 'weekday'), 'Monday first; no weekend.');
        $this->assertSame(3, collect($grid['subjects'])->firstWhere('name', 'Mathematics')['planned']);
        $this->assertCount(5, $grid['entries']);

        $this->assertContains($this->membership($tigist), array_column($this->getJson('/api/v1/timetable/teachers')->assertOk()->json('data'), 'id'));

        $mine = $this->switchTo($tigist)->fromApp()->getJson('/api/v1/timetable/teachers/me')->assertOk()->json('entries');
        $this->assertCount(4, $mine);
    }

    public function test_the_day_skips_weekends_and_holidays_and_shows_substitutions(): void
    {
        $tigist = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tigist']));
        $abebe = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Abebe']));
        $busy = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Busy']));
        $maths = $this->lesson('Grade 1 A', 1, 'P1', 'Mathematics', $tigist)->json('id');
        $this->lesson('Grade 2 A', 1, 'P1', 'English', $busy)->assertCreated();
        $this->lesson('Grade 1 A', 1, 'P2', 'English', $tigist)->assertCreated();

        // Monday 7 September 2026.
        $day = $this->getJson('/api/v1/timetable/day?date=2026-09-07&teacher='.$this->membership($tigist))->assertOk()->json();
        $this->assertNull($day['closed']);
        $this->assertSame(['P1', 'P2'], array_column(array_column($day['lessons'], 'period'), 'name'));
        $this->getJson('/api/v1/timetable/day?date=2026-09-05&teacher=me')->assertJsonPath('closed', 'Weekend');
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Meskel', 'starts_on' => '2026-09-28', 'ends_on' => '2026-09-28'])->assertCreated();
        $this->getJson('/api/v1/timetable/day?date=2026-09-28&section='.$this->sections['Grade 1 A'])->assertJsonPath('closed', 'Meskel');
        $this->getJson('/api/v1/timetable/day?date=2025-09-08&teacher=me')->assertJsonPath('lessons', []);

        // Tigist is absent: who is free at P1? Not Tigist, not Busy.
        $absence = $this->getJson('/api/v1/timetable/absence?date=2026-09-07&teacher='.$this->membership($tigist))->assertOk()->json();
        $this->assertCount(2, $absence['lessons']);
        $free = array_column($absence['lessons'][0]['free'], 'name');
        $this->assertContains('Abebe', $free);
        $this->assertNotContains('Busy', $free);
        $this->assertNotContains('Tigist', $free);

        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-07', 'substitute' => $this->membership($busy)])
            ->assertStatus(422)->assertJsonValidationErrors('substitute');
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-08', 'substitute' => $this->membership($abebe)])
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-28', 'substitute' => $this->membership($abebe)])
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-07', 'substitute' => $this->membership($abebe), 'note' => 'Doctor'])
            ->assertOk()->assertJsonPath('substitute.name', 'Abebe');

        // Abebe now teaches at P1 that day, and is no longer free then.
        $this->assertSame(['Mathematics'], array_column(array_column($this->getJson('/api/v1/timetable/day?date=2026-09-07&teacher='.$this->membership($abebe))->json('lessons'), 'subject'), 'name'));
        $this->getJson('/api/v1/timetable/day?date=2026-09-07&teacher='.$this->membership($tigist))->assertJsonPath('lessons.0.substitution.substitute.name', 'Abebe');

        // No substitute: the lesson does not take place.
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-07', 'substitute' => null])->assertOk()->assertJsonPath('substitute', null);
        $this->assertSame(1, $this->inSchool($this->school, fn () => Substitution::query()->count()), 'Changed, not added twice.');
        $this->getJson('/api/v1/timetable/substitutions?date=2026-09-07')->assertOk()->assertJsonCount(1, 'data');

        // Teachers may look but not change.
        $this->switchTo($abebe)->fromApp()->putJson('/api/v1/timetable/substitutions', ['lesson' => $maths, 'date' => '2026-09-07'])->assertForbidden();

        // Moving the lesson to another time drops its substitutions (they were for the old time).
        $this->switchTo($this->owner)->fromApp()->putJson("/api/v1/timetable/entries/$maths", [
            'weekday' => 2, 'period' => $this->periods['P1'], 'subject' => $this->subjects['Mathematics'], 'teacher' => $this->membership($tigist),
        ])->assertOk();
        $this->assertSame(0, $this->inSchool($this->school, fn () => Substitution::query()->count()));
    }

    public function test_bells_in_use_are_protected(): void
    {
        $this->lesson('Grade 1 A', 1, 'P1', 'Mathematics')->assertCreated();
        $schedule = $this->getJson('/api/v1/timetable/bells')->json('data.0.id');

        $this->deleteJson('/api/v1/timetable/periods/'.$this->periods['P1'])->assertStatus(409);
        $this->deleteJson("/api/v1/timetable/bells/$schedule")->assertStatus(409);
        $this->putJson("/api/v1/timetable/bells/$schedule", ['name' => 'Normal day', 'weekdays' => [2, 3, 4]])->assertStatus(422);
        $this->putJson('/api/v1/timetable/periods/'.$this->periods['P1'], ['name' => 'P1', 'starts_at' => '08:00', 'ends_at' => '08:40', 'is_break' => true])->assertStatus(422);

        $this->deleteJson('/api/v1/timetable/periods/'.$this->periods['P2'])->assertOk();
    }

    public function test_the_free_plan_has_no_timetable(): void
    {
        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'free')->value('id')])->save();
        $this->getJson('/api/v1/timetable/bells')->assertForbidden();
    }
}
