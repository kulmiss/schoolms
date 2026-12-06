<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\StaffAttendance;
use Tests\TestCase;

final class QrTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-09-08'; // Tuesday

    private School $school;

    private User $owner;

    private User $classTeacher;

    private string $section;

    /** @var array<string, string> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('07:30');
        $this->school = $this->makeSchool([
            'timezone' => 'Africa/Nairobi', 'weekend_days' => [0, 6], 'plan_id' => Plan::query()->where('key', 'basic')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->classTeacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Halima Noor']));
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->section = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->section", ['name' => 'A', 'class_teacher' => $this->membership($this->classTeacher)])->assertOk();

        foreach (['Amina', 'Brian'] as $name) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02',
                'admitted_on' => '2026-09-01', 'section' => $this->section,
            ])->assertCreated()->json('id');
        }

        $this->putJson('/api/v1/attendance/settings', ['late_after' => '07:45'])->assertOk();
    }

    private function at(string $time, string $day = self::TODAY): void
    {
        $this->travelTo(CarbonImmutable::parse("$day $time:00", 'Africa/Nairobi'));
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    /** @return array<string, string> name => QR text */
    private function cards(): array
    {
        return collect($this->getJson("/api/v1/attendance/cards?section=$this->section")->assertOk()->json('data'))
            ->mapWithKeys(fn (array $c): array => [explode(' ', $c['name'])[0] => $c['qr']])->all();
    }

    public function test_cards_have_random_codes_and_a_lost_card_gets_a_new_one(): void
    {
        $cards = $this->cards();
        $this->assertMatchesRegularExpression('/^SMS1:[A-Za-z0-9]{32}$/', $cards['Amina']);
        $this->assertStringNotContainsString('Amina', $cards['Amina']);
        $this->assertSame($cards, $this->cards(), 'The same card prints again.');

        $new = $this->postJson('/api/v1/attendance/cards/renew', ['type' => 'student', 'id' => $this->students['Amina']])->assertOk()->json('qr');
        $this->assertNotSame($cards['Amina'], $new);
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/attendance/scan', ['code' => $new])->assertOk()->assertJsonPath('name', 'Amina Otieno');
    }

    public function test_the_gate_marks_arrivals_present_or_late_and_the_teacher_finishes_the_list(): void
    {
        $cards = $this->cards();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertOk()
            ->assertJsonPath('result', 'present')->assertJsonPath('label', 'Grade 1 A')->assertJsonPath('time', '07:30');

        $this->at('07:52');
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Brian']])->assertOk()->assertJsonPath('result', 'late')->assertJsonPath('status', 'Late');
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Brian']])->assertOk()->assertJsonPath('result', 'already');
        $this->assertSame(['late'], $this->inSchool($this->school, fn () => AttendanceAlert::query()->pluck('kind')->all()));

        // The teacher sees the scans, the list counts as not taken yet, and saving it works.
        $this->switchTo($this->classTeacher)->fromApp();
        $sheet = $this->getJson('/api/v1/attendance/sheet?section='.$this->section.'&date='.self::TODAY)->assertOk()->assertJsonPath('taken', null);
        $statuses = collect($sheet->json('statuses'))->pluck('id', 'key');
        $this->assertSame([$statuses['present'], $statuses['late']], array_column(array_column($sheet->json('students'), 'mark'), 'status'));
        $this->assertSame([$cards['Amina'], $cards['Brian']], array_column($sheet->json('students'), 'qr'));
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('classes.0.taken.done', false);
        // Scans alone are not a taken list: reports do not count them yet.
        $this->getJson("/api/v1/attendance/month?section=$this->section&from=".self::TODAY.'&to='.self::TODAY)
            ->assertJsonPath('students.0.cells.'.self::TODAY, null)->assertJsonPath('students.0.totals.days', 0);

        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => self::TODAY, 'base_version' => 0, 'marks' => [
            ['student' => $this->students['Amina'], 'status' => $statuses['present']],
            ['student' => $this->students['Brian'], 'status' => $statuses['present']],
        ]])->assertOk()->assertJsonPath('taken.version', 1)->assertJsonPath('taken.counts.late', 0);
        $this->assertSame(1, $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'attendance.taken')->count()));
        $this->assertSame(0, $this->inSchool($this->school, fn () => AttendanceAlert::query()->count()), 'Brian was not late after all.');

        // After the teacher's list, a scan never changes a mark.
        $this->switchTo($this->owner)->fromApp();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Brian']])->assertJsonPath('result', 'already')->assertJsonPath('status', 'Present');
    }

    public function test_with_no_late_time_every_arrival_is_present(): void
    {
        // "Empty = never late": clearing the time is saved, and late arrivals count as present.
        $this->putJson('/api/v1/attendance/settings', ['late_after' => null])->assertOk()->assertJsonPath('late_after', null);
        $this->getJson('/api/v1/attendance/statuses')->assertOk()->assertJsonPath('settings.late_after', null);

        $this->at('09:30');
        $this->postJson('/api/v1/attendance/scan', ['code' => $this->cards()['Brian']])->assertOk()->assertJsonPath('result', 'present');
    }

    public function test_scans_that_cannot_count_say_why(): void
    {
        $cards = $this->cards();
        $this->postJson('/api/v1/attendance/scan', ['code' => 'https://example.com'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina'], 'scanned_at' => '2026-09-07T08:00:00+03:00'])->assertJsonValidationErrors('scanned_at');
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina'], 'scanned_at' => '2026-09-08T09:00:00+03:00'])->assertJsonValidationErrors('scanned_at');

        $this->postJson("/api/v1/students/{$this->students['Brian']}/leave", ['left_on' => '2026-09-07', 'reason' => 'Moved'])->assertOk();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Brian']])->assertJsonValidationErrors('code');

        $this->at('09:00', '2026-09-12'); // Saturday
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertJsonPath('errors.code.0', 'The school is closed today.');

        $this->at('09:00');
        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertOk();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertJsonPath('errors.code.0', 'Gate scanning works when attendance is taken once a day.');

        // Another school's kiosk does not know this school's cards.
        $other = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'basic')->value('id')]);
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertJsonValidationErrors('code');
    }

    public function test_only_the_office_scans_at_the_gate_and_only_on_paid_plans(): void
    {
        $cards = $this->cards();
        $this->switchTo($this->classTeacher)->fromApp();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertForbidden();
        $this->getJson("/api/v1/attendance/cards?section=$this->section")->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'free')->value('id')])->save();
        $this->postJson('/api/v1/attendance/scan', ['code' => $cards['Amina']])->assertForbidden();
        // Free plan: the class list has no card codes.
        $this->getJson('/api/v1/attendance/sheet?section='.$this->section.'&date='.self::TODAY)->assertJsonPath('students.0.qr', null);
    }

    public function test_staff_check_in_with_their_card_or_their_phone(): void
    {
        $card = collect($this->getJson('/api/v1/attendance/cards/staff')->assertOk()->json('data'))->firstWhere('name', 'Halima Noor')['qr'];

        $this->at('07:10');
        $this->postJson('/api/v1/attendance/scan', ['code' => $card])->assertOk()->assertJsonPath('kind', 'staff')->assertJsonPath('result', 'in');
        $this->at('07:11');
        $this->postJson('/api/v1/attendance/scan', ['code' => $card])->assertJsonPath('result', 'already_in');
        $this->at('16:05');
        $this->postJson('/api/v1/attendance/scan', ['code' => $card])->assertJsonPath('result', 'out')->assertJsonPath('time', '16:05');
        $this->postJson('/api/v1/attendance/scan', ['code' => $card])->assertJsonPath('result', 'already_out');

        // The office's list of the day.
        $day = collect($this->getJson('/api/v1/attendance/staff')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(['in' => '07:10', 'out' => '16:05', 'method' => 'gate'], array_intersect_key($day['Halima Noor'], array_flip(['in', 'out', 'method'])));

        // Next day from her phone.
        $this->at('07:20', '2026-09-09');
        $this->switchTo($this->classTeacher)->fromApp();
        $this->getJson('/api/v1/attendance/staff/me')->assertJsonPath('today', null)->assertJsonPath('self_allowed', true);
        $this->postJson('/api/v1/attendance/staff/me', ['action' => 'out'])->assertJsonValidationErrors('action');
        $this->postJson('/api/v1/attendance/staff/me', ['action' => 'in'])->assertOk()->assertJsonPath('result', 'in')->assertJsonPath('today.in', '07:20');
        $this->postJson('/api/v1/attendance/staff/me', ['action' => 'in'])->assertJsonPath('result', 'already_in');

        // The school can allow the gate only.
        $this->switchTo($this->owner)->fromApp()->putJson('/api/v1/attendance/settings', ['staff_self' => false])->assertOk();
        $this->switchTo($this->classTeacher)->fromApp()->postJson('/api/v1/attendance/staff/me', ['action' => 'out'])->assertForbidden();
        $this->assertSame(2, $this->inSchool($this->school, fn () => StaffAttendance::query()->count()));
    }

    public function test_parents_have_no_check_in_and_free_plans_no_staff_attendance(): void
    {
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp()->getJson('/api/v1/attendance/staff/me')->assertForbidden();

        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'free')->value('id')])->save();
        $this->switchTo($this->classTeacher)->fromApp()->getJson('/api/v1/attendance/staff/me')->assertForbidden();
    }
}
