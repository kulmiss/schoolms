<?php

declare(strict_types=1);

namespace Modules\Calendar\Tests;

use App\Access\DefaultRoles;
use App\Models\Branch;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Calendar\SchoolCalendar;
use Tests\TestCase;

final class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // Saturday + Sunday off.
        $this->school = $this->makeSchool(['weekend_days' => [0, 6]]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function event(string $title, string $audience, array $extra = []): void
    {
        $this->postJson('/api/v1/calendar/events', $extra + ['title' => $title, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-10', 'audience' => $audience])
            ->assertCreated();
    }

    public function test_holidays_and_events_in_a_range(): void
    {
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Winter break', 'starts_on' => '2026-12-21', 'ends_on' => '2027-01-02'])->assertCreated();
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Old', 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-01'])->assertCreated();
        $this->event('Sports day', 'everyone', ['starts_at' => '09:00', 'ends_at' => '15:30']);

        $this->getJson('/api/v1/calendar?from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertJsonPath('holidays.0.name', 'Winter break')->assertJsonCount(1, 'holidays')
            ->assertJsonPath('events.0.title', 'Sports day')->assertJsonPath('events.0.starts_at', '09:00');

        // A holiday that crosses into the range is included.
        $this->getJson('/api/v1/calendar?from=2027-01-01&to=2027-01-31')->assertJsonCount(1, 'holidays');
        $this->getJson('/api/v1/calendar?from=2026-12-31&to=2026-12-01')->assertStatus(422);
        $this->getJson('/api/v1/calendar?from=2026-01-01&to=2027-12-31')->assertStatus(422);
    }

    public function test_input_rules(): void
    {
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'X', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-20'])->assertStatus(422);
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'X', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'])->assertStatus(422);
        $this->postJson('/api/v1/calendar/events', ['title' => 'X', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-10', 'audience' => 'aliens'])->assertStatus(422);
        $this->postJson('/api/v1/calendar/events', ['title' => 'X', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-10', 'audience' => 'staff', 'starts_at' => '10:00'])->assertStatus(422);
        $this->postJson('/api/v1/calendar/events', ['title' => 'X', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-10', 'audience' => 'staff', 'starts_at' => '10:00', 'ends_at' => '09:00'])
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        // Over two days, ending earlier in the day is fine.
        $this->postJson('/api/v1/calendar/events', ['title' => 'Camp', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-11', 'audience' => 'students', 'starts_at' => '16:00', 'ends_at' => '10:00'])->assertCreated();
        $foreign = $this->inSchool($this->makeSchool(), fn () => Branch::factory()->create())->ulid;
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'X', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21', 'branch' => $foreign])->assertStatus(422);
    }

    public function test_parents_and_students_see_only_events_meant_for_them(): void
    {
        foreach (['everyone', 'staff', 'parents', 'students'] as $audience) {
            $this->event("For $audience", $audience);
        }

        $see = fn (User $u) => array_column($this->switchTo($u)->fromApp()->getJson('/api/v1/calendar?from=2026-12-01&to=2026-12-31')->json('events'), 'title');

        $this->assertSame(['For everyone', 'For staff', 'For parents', 'For students'], $see($this->withRole($this->school, DefaultRoles::TEACHER)));
        $this->assertSame(['For everyone', 'For parents'], $see($this->withRole($this->school, DefaultRoles::PARENT)));
        $this->assertSame(['For everyone', 'For students'], $see($this->withRole($this->school, DefaultRoles::STUDENT)));

        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp()
            ->postJson('/api/v1/calendar/holidays', ['name' => 'X', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21'])->assertForbidden();
    }

    public function test_the_school_is_closed_on_weekends_and_holidays(): void
    {
        $north = $this->inSchool($this->school, fn () => Branch::factory()->create());
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'All', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-25'])->assertCreated();
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'North only', 'starts_on' => '2026-12-22', 'ends_on' => '2026-12-22', 'branch' => $north->ulid])->assertCreated();

        $this->inSchool($this->school, function () use ($north): void {
            $calendar = app(SchoolCalendar::class);
            $this->assertFalse($calendar->isOpen('2026-12-19'), 'Saturday');
            $this->assertTrue($calendar->isOpen('2026-12-22'), 'The North holiday does not close other branches.');
            $this->assertFalse($calendar->isOpen('2026-12-22', $north->id));
            $this->assertSame('All', $calendar->holidayOn('2026-12-25')?->name);
            // Mon 21 - Sun 27 Dec: 21, 23 open (22 open without branch); 24, 25 holiday; 26, 27 weekend.
            $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-23'], $calendar->openDaysBetween('2026-12-21', '2026-12-27'));
            $this->assertSame(['2026-12-21', '2026-12-23'], $calendar->openDaysBetween('2026-12-21', '2026-12-27', $north->id));
            // The same answers for many branches at once.
            $open = $calendar->openOnDay('2026-12-22');
            $this->assertTrue($open(null));
            $this->assertFalse($open($north->id));
            $this->assertFalse($calendar->openOnDay('2026-12-25')(null));
            $this->assertFalse($calendar->openOnDay('2026-12-19')(null), 'Saturday');
        });
    }

    public function test_today_is_the_date_where_the_school_is(): void
    {
        // 22:30 UTC on 1 Dec is already 2 Dec in Addis Ababa (UTC+3) and still 1 Dec in Lima (UTC-5).
        $this->travelTo(CarbonImmutable::parse('2026-12-01 22:30:00', 'UTC'));
        $addis = $this->makeSchool(['timezone' => 'Africa/Addis_Ababa']);
        $lima = $this->makeSchool(['timezone' => 'America/Lima']);

        $this->assertSame('2026-12-02', $this->inSchool($addis, fn (): string => app(SchoolCalendar::class)->today()));
        $this->assertSame('2026-12-01', $this->inSchool($lima, fn (): string => app(SchoolCalendar::class)->today()));
    }

    public function test_deleted_holidays_go_to_the_bin_and_stop_closing_the_school(): void
    {
        $id = $this->postJson('/api/v1/calendar/holidays', ['name' => 'Oops', 'starts_on' => '2026-12-23', 'ends_on' => '2026-12-23'])->json('id');
        $this->deleteJson("/api/v1/calendar/holidays/$id")->assertOk();

        $this->assertTrue($this->inSchool($this->school, fn () => app(SchoolCalendar::class)->isOpen('2026-12-23')));
        $this->getJson('/api/v1/recycle-bin/holiday')->assertJsonPath('data.0.label', 'Oops');
        $this->postJson("/api/v1/recycle-bin/holiday/$id/restore")->assertOk();
        $this->assertFalse($this->inSchool($this->school, fn () => app(SchoolCalendar::class)->isOpen('2026-12-23')));
    }
}
