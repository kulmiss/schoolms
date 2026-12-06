<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Attendance\AttendanceBook;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Models\AttendanceStatus;
use Tests\TestCase;

final class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-09-08';     // Tuesday

    private const YESTERDAY = '2026-09-07'; // Monday

    private School $school;

    private User $owner;

    private User $classTeacher;

    private User $otherTeacher;

    private string $section;

    private string $otherSection;

    private string $class;

    /** @var array<string, string> first name => student id */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 on Tuesday 8 Sep in Nairobi.
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00:00', 'Africa/Nairobi'));

        $this->school = $this->makeSchool([
            'code' => 'HS', 'timezone' => 'Africa/Nairobi', 'week_start' => 1, 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->classTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->otherTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->class = (string) $class['id'];
        $this->section = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->section", ['name' => 'A', 'class_teacher' => $this->membership($this->classTeacher)])->assertOk();
        $this->otherSection = (string) $this->postJson("/api/v1/academic/classes/{$class['id']}/sections", ['name' => 'B'])->assertCreated()->json('id');

        foreach (['Amina' => '2026-09-01', 'Brian' => '2026-09-01', 'Chebet' => self::TODAY, 'Dawit' => '2026-09-01'] as $name => $from) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02',
                'admitted_on' => $from, 'section' => $this->section,
            ])->assertCreated()->json('id');
        }

        // Dawit left on Friday 4 Sep: on the list until then, not after.
        $this->postJson("/api/v1/students/{$this->students['Dawit']}/leave", ['left_on' => '2026-09-04', 'reason' => 'Moved'])->assertOk();
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    /** @return array<string, string> key => status id */
    private function statuses(): array
    {
        return collect($this->getJson('/api/v1/attendance/statuses')->assertOk()->json('data'))
            ->mapWithKeys(fn (array $s): array => [$s['key'] ?? $s['name'] => $s['id']])->all();
    }

    private function sheet(string $date, ?string $lesson = null, ?string $section = null): TestResponse
    {
        return $this->getJson('/api/v1/attendance/sheet?'.http_build_query(array_filter(['section' => $section ?? $this->section, 'date' => $date, 'lesson' => $lesson])));
    }

    /**
     * @param  array<string, string>  $marks  first name => status key (or name)
     * @param  array<string, mixed>  $extra
     */
    private function save(string $date, array $marks, array $extra = []): TestResponse
    {
        $statuses = $this->statuses();

        return $this->putJson('/api/v1/attendance/sheet', $extra + [
            'section' => $this->section, 'date' => $date,
            'marks' => array_map(fn (string $name, string $status): array => ['student' => $this->students[$name] ?? $name, 'status' => $statuses[$status] ?? $status],
                array_keys($marks), array_values($marks)),
        ]);
    }

    public function test_the_built_in_marks_exist_once_and_the_school_adds_its_own(): void
    {
        $this->assertSame(['present', 'absent', 'late', 'excused'], array_keys($this->statuses()));
        $this->statuses();
        $this->assertSame(4, $this->inSchool($this->school, fn () => AttendanceStatus::query()->count()));

        $sick = $this->postJson('/api/v1/attendance/statuses', ['name' => 'Sick', 'code' => 's', 'color' => 'purple', 'counts_as' => 'excused'])
            ->assertCreated()->assertJsonPath('code', 'S')->json('id');
        $this->postJson('/api/v1/attendance/statuses', ['name' => 'Sick', 'code' => 'X', 'color' => 'blue', 'counts_as' => 'excused'])->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/attendance/statuses', ['name' => 'Odd', 'code' => 'O', 'color' => 'pink', 'counts_as' => 'maybe'])->assertJsonValidationErrors(['color', 'counts_as']);

        $present = $this->statuses()['present'];
        $this->patchJson("/api/v1/attendance/statuses/$present", ['counts_as' => 'absent'])->assertJsonValidationErrors('counts_as');
        $this->patchJson("/api/v1/attendance/statuses/$present", ['is_active' => false])->assertJsonValidationErrors('is_active');
        $this->patchJson("/api/v1/attendance/statuses/$present", ['name' => 'Here'])->assertOk()->assertJsonPath('name', 'Here');
        $this->deleteJson("/api/v1/attendance/statuses/$present")->assertJsonValidationErrors('status');
        $this->deleteJson("/api/v1/attendance/statuses/$sick")->assertOk();

        // Teachers use the marks; only the office changes them.
        $this->switchTo($this->classTeacher)->fromApp()->getJson('/api/v1/attendance/statuses')->assertOk();
        $this->postJson('/api/v1/attendance/statuses', ['name' => 'Trip', 'code' => 'T', 'color' => 'blue', 'counts_as' => 'present'])->assertForbidden();
    }

    public function test_the_class_teacher_takes_todays_attendance_and_parents_get_alerts(): void
    {
        $this->switchTo($this->classTeacher)->fromApp();

        $sheet = $this->sheet(self::TODAY)->assertOk()->assertJsonPath('closed', null)->assertJsonPath('locked', null)->assertJsonPath('taken', null);
        // Dawit left last week; Chebet joined today.
        $this->assertSame(['Amina Otieno', 'Brian Otieno', 'Chebet Otieno'], array_column($sheet->json('students'), 'name'));

        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'late'])->assertOk()
            ->assertJsonPath('taken.counts', ['present' => 1, 'absent' => 1, 'late' => 1, 'excused' => 0])
            ->assertJsonPath('students.1.mark.note', null);

        $this->inSchool($this->school, function (): void {
            $this->assertSame(['absent', 'late'], AttendanceAlert::query()->orderBy('kind')->pluck('kind')->all());
            $this->assertSame('attendance.taken', ActivityEntry::query()->latest('id')->value('action'));
        });

        // Brian came after all: the unsent alert goes away. Fixing it is allowed all day.
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'late', 'Chebet' => 'present'])->assertOk()
            ->assertJsonPath('taken.counts', ['present' => 2, 'absent' => 0, 'late' => 1, 'excused' => 0]);

        $this->inSchool($this->school, function (): void {
            $this->assertSame(1, AttendanceSession::query()->count());
            $this->assertSame(3, AttendanceRecord::query()->count());
            $this->assertSame(['late'], AttendanceAlert::query()->pluck('kind')->all());
            $entry = ActivityEntry::query()->latest('id')->firstOrFail();
            $this->assertSame('attendance.changed', $entry->action);
            $this->assertSame(['marks_changed' => ['new' => 2]], $entry->changes);
        });
    }

    public function test_a_sent_alert_stays_when_the_mark_is_fixed(): void
    {
        $this->save(self::TODAY, ['Amina' => 'absent', 'Brian' => 'present', 'Chebet' => 'present'])->assertOk();
        $this->inSchool($this->school, fn () => AttendanceAlert::query()->update(['sent_at' => now()]));

        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'])->assertOk();
        $this->assertSame(1, $this->inSchool($this->school, fn () => AttendanceAlert::query()->count()));
    }

    public function test_after_the_day_only_the_office_can_change_it(): void
    {
        $this->switchTo($this->classTeacher)->fromApp();
        $this->sheet(self::YESTERDAY)->assertOk()->assertJsonPath('locked', 'only_today');
        $this->save(self::YESTERDAY, ['Amina' => 'present', 'Brian' => 'present', 'Dawit' => 'present'])
            ->assertForbidden()->assertJsonPath('message', 'Only the office can change attendance after the day. Ask the principal or the registrar.');

        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->switchTo($registrar)->fromApp();
        $this->sheet(self::YESTERDAY)->assertJsonPath('locked', null);
        // Yesterday Chebet had not joined yet; Dawit had left last Friday.
        $this->save(self::YESTERDAY, ['Amina' => 'present', 'Brian' => 'excused'])->assertOk();

        // At midnight school time "today" moves on, also for the teacher.
        $this->travelTo(CarbonImmutable::parse('2026-09-08 23:59:00', 'Africa/Nairobi'));
        $this->switchTo($this->classTeacher)->fromApp()->sheet(self::TODAY)->assertJsonPath('locked', null);
        $this->travelTo(CarbonImmutable::parse('2026-09-09 00:01:00', 'Africa/Nairobi'));
        $this->switchTo($this->classTeacher)->fromApp()->sheet(self::TODAY)->assertJsonPath('locked', 'only_today');
    }

    public function test_only_the_right_people_see_and_take_a_list(): void
    {
        // Not the class teacher: does not even see the section (teacher scope).
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->sheet(self::TODAY)->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/attendance/sections')->assertOk()->json('data'));

        $this->switchTo($this->classTeacher)->fromApp();
        $this->assertSame(['Grade 1 A'], array_column($this->getJson('/api/v1/attendance/sections')->json('data'), 'label'));
        // Section B: no class teacher, not hers.
        $this->sheet(self::TODAY, section: $this->otherSection)->assertNotFound();

        // A parent has no attendance right at all (portal comes in Phase 6).
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->sheet(self::TODAY)->assertForbidden();

        // Another school never sees this school's section.
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->sheet(self::TODAY)->assertNotFound();
    }

    public function test_closed_days_cannot_be_taken(): void
    {
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Founders day', 'starts_on' => '2026-09-03', 'ends_on' => '2026-09-03'])->assertCreated();

        $this->sheet('2026-09-03')->assertOk()->assertJsonPath('closed', 'holiday')->assertJsonPath('holiday', 'Founders day')->assertJsonPath('students', []);
        $this->sheet('2026-09-05')->assertJsonPath('closed', 'weekend');
        $this->sheet('2026-09-09')->assertJsonPath('closed', 'future');
        $this->sheet('2026-08-20')->assertJsonPath('closed', 'no_year');

        foreach (['2026-09-03', '2026-09-05', '2026-09-09', '2026-08-20'] as $day) {
            $this->save($day, ['Amina' => 'present', 'Brian' => 'present'])->assertJsonValidationErrors('date');
        }

        $this->assertSame(0, $this->inSchool($this->school, fn () => AttendanceSession::query()->count()));
    }

    public function test_an_archived_year_can_be_read_but_not_changed(): void
    {
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'])->assertOk();
        $this->inSchool($this->school, fn () => AcademicYear::query()->update(['archived_at' => now()]));

        $this->sheet(self::TODAY)->assertJsonPath('locked', 'archived')->assertJsonPath('taken.counts.present', 3);
        $this->save(self::TODAY, ['Amina' => 'absent', 'Brian' => 'present', 'Chebet' => 'present'])->assertForbidden();
    }

    public function test_the_list_must_match_the_class(): void
    {
        // Brian is missing.
        $this->save(self::TODAY, ['Amina' => 'present', 'Chebet' => 'present'])->assertJsonValidationErrors('marks');
        // Dawit left; not on today's list.
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present', 'Dawit' => 'present'])->assertJsonValidationErrors('marks');
        // A student twice.
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => self::TODAY, 'marks' => [
            ['student' => $this->students['Amina'], 'status' => $this->statuses()['present']],
            ['student' => $this->students['Amina'], 'status' => $this->statuses()['present']],
        ]])->assertJsonValidationErrors('marks.1.student');
        // A mark that is turned off.
        $late = $this->statuses()['late'];
        $this->patchJson("/api/v1/attendance/statuses/$late", ['is_active' => false])->assertOk();
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => $late, 'Chebet' => 'present'])->assertJsonValidationErrors('marks');
        // A note longer than 200 letters; a short note is kept (spaces trimmed).
        $marks = fn (string $note): array => [
            ['student' => $this->students['Amina'], 'status' => $this->statuses()['present'], 'note' => $note],
            ['student' => $this->students['Brian'], 'status' => $this->statuses()['present']],
            ['student' => $this->students['Chebet'], 'status' => $this->statuses()['present']],
        ];
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => self::TODAY, 'marks' => $marks(str_repeat('x', 201))])
            ->assertJsonValidationErrors('marks.0.note');
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => self::TODAY, 'marks' => $marks('  Came with mother  ')])
            ->assertOk()->assertJsonPath('students.0.mark.note', 'Came with mother');

        $this->assertSame(1, $this->inSchool($this->school, fn () => AttendanceSession::query()->count()));
    }

    public function test_an_offline_save_sent_twice_is_saved_once(): void
    {
        $id = (string) Str::uuid();
        $marks = ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'present'];

        $this->save(self::TODAY, $marks, ['client_id' => $id])->assertOk();
        $this->save(self::TODAY, $marks, ['client_id' => $id])->assertOk()->assertJsonPath('taken.counts.absent', 1);

        $this->inSchool($this->school, function (): void {
            $this->assertSame(1, AttendanceSession::query()->count());
            $this->assertSame(1, AttendanceAlert::query()->count());
            $this->assertSame(1, ActivityEntry::query()->where('action', 'attendance.taken')->count());
            $this->assertSame(0, ActivityEntry::query()->where('action', 'attendance.changed')->count());
        });

        // The same save id for another day is refused.
        $this->save(self::YESTERDAY, ['Amina' => 'present', 'Brian' => 'present'], ['client_id' => $id])->assertJsonValidationErrors('client_id');
    }

    public function test_a_save_made_on_an_older_copy_is_refused(): void
    {
        $marks = ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'];
        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::TODAY, $marks, ['base_version' => 0])->assertOk()->assertJsonPath('taken.version', 1);

        // The registrar fixes Brian; the teacher's phone still has version 1.
        $this->switchTo($this->withRole($this->school, DefaultRoles::REGISTRAR))->fromApp();
        $this->save(self::TODAY, ['Brian' => 'late'] + $marks, ['base_version' => 1])->assertOk()->assertJsonPath('taken.version', 2);

        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'absent'] + $marks, ['base_version' => 1])->assertStatus(409)
            ->assertJsonPath('message', 'Someone changed this list after you opened it. Reload the page to see it.');
        // "Not taken yet" on the phone, but someone took it meanwhile.
        $this->save(self::TODAY, $marks, ['base_version' => 0])->assertStatus(409);

        $this->sheet(self::TODAY)->assertJsonPath('taken.version', 2)->assertJsonPath('taken.counts.late', 1)->assertJsonPath('taken.counts.absent', 0);
    }

    /** Q22/D78 */
    public function test_a_list_saved_offline_on_its_day_may_arrive_later_and_is_marked_sent_late(): void
    {
        $this->switchTo($this->classTeacher)->fromApp();
        $id = (string) Str::uuid();
        // Kept on the phone on Monday at 23:59 school time (20:59 UTC); sent on Tuesday.
        $late = ['client_id' => $id, 'base_version' => 0, 'saved_at' => '2026-09-07T20:59:00Z'];

        $this->save(self::YESTERDAY, ['Amina' => 'absent', 'Brian' => 'present'], $late)->assertOk()
            ->assertJsonPath('taken.counts.absent', 1)
            ->assertJsonPath('taken.sent_late', '2026-09-07T20:59:00+00:00')
            ->assertJsonPath('locked', 'only_today');
        // The phone sends it again (no answer the first time): saved once.
        $this->save(self::YESTERDAY, ['Amina' => 'absent', 'Brian' => 'present'], $late)->assertOk();

        $this->inSchool($this->school, function (): void {
            $this->assertSame(1, AttendanceSession::query()->count());
            $entry = ActivityEntry::query()->where('action', 'attendance.taken')->sole();
            $this->assertSame(['new' => '2026-09-07 23:59'], $entry->changes['sent_late']);
            // A parent alert is recorded as for any absence.
            $this->assertSame(1, AttendanceAlert::query()->count());
        });

        // Sent on time (on the day, with the phone's time): a normal save, not "sent late".
        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'],
            ['client_id' => (string) Str::uuid(), 'base_version' => 0, 'saved_at' => '2026-09-08T06:00:00Z'])
            ->assertOk()->assertJsonPath('taken.sent_late', null);
    }

    public function test_a_late_list_never_overwrites_the_office(): void
    {
        // The teacher's phone kept Monday's list (not taken yet) while the office took it.
        $this->switchTo($this->withRole($this->school, DefaultRoles::REGISTRAR))->fromApp();
        $this->save(self::YESTERDAY, ['Amina' => 'excused', 'Brian' => 'present'])->assertOk();

        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::YESTERDAY, ['Amina' => 'absent', 'Brian' => 'absent'],
            ['client_id' => (string) Str::uuid(), 'base_version' => 0, 'saved_at' => '2026-09-07T08:00:00Z'])
            ->assertStatus(409)->assertJsonPath('message', 'Someone changed this list after you opened it. Reload the page to see it.');

        $this->sheet(self::YESTERDAY)->assertJsonPath('taken.version', 1)->assertJsonPath('taken.counts.excused', 1)
            ->assertJsonPath('taken.counts.absent', 0)->assertJsonPath('taken.sent_late', null);
    }

    public function test_a_late_list_must_be_saved_on_its_day_and_sent_within_three_days(): void
    {
        $this->switchTo($this->classTeacher)->fromApp();
        $marks = ['Amina' => 'absent', 'Brian' => 'present'];
        $send = fn (array $extra) => $this->save(self::YESTERDAY, $marks, $extra + ['client_id' => (string) Str::uuid(), 'base_version' => 0]);
        $office = 'Only the office can change attendance after the day. Ask the principal or the registrar.';

        // Saved on Tuesday 00:30 school time: not on Monday.
        $send(['saved_at' => '2026-09-07T21:30:00Z'])->assertForbidden()
            ->assertJsonPath('message', 'This list was not saved on the phone on its own day. Ask the office to enter it.');
        // A phone clock ahead of the school.
        $send(['saved_at' => '2026-09-08T08:00:00Z'])->assertForbidden()
            ->assertJsonPath('message', 'The phone\'s clock is wrong (the save is in the future). Ask the office to enter this list.');
        // Not an offline save: no save id, or no version.
        $this->save(self::YESTERDAY, $marks, ['base_version' => 0, 'saved_at' => '2026-09-07T08:00:00Z'])->assertForbidden()->assertJsonPath('message', $office);
        $this->save(self::YESTERDAY, $marks, ['client_id' => (string) Str::uuid(), 'saved_at' => '2026-09-07T08:00:00Z'])->assertForbidden()->assertJsonPath('message', $office);
        $this->save(self::YESTERDAY, $marks, ['client_id' => 'not-a-uuid', 'base_version' => 0, 'saved_at' => 'soon'])->assertJsonValidationErrors(['client_id', 'saved_at']);

        // Three days later is the last day: Thursday 10 Sep until 23:59 school time.
        $this->assertSame(3, AttendanceBook::SENT_LATE_DAYS);
        $this->travelTo(CarbonImmutable::parse('2026-09-11 00:01:00', 'Africa/Nairobi'));
        $this->switchTo($this->classTeacher)->fromApp();
        $send(['saved_at' => '2026-09-07T08:00:00Z'])->assertForbidden()
            ->assertJsonPath('message', 'This list was sent more than 3 days late. Ask the office to enter it.');
        $this->travelTo(CarbonImmutable::parse('2026-09-10 23:59:00', 'Africa/Nairobi'));
        $this->switchTo($this->classTeacher)->fromApp();
        $send(['saved_at' => '2026-09-07T08:00:00Z'])->assertOk()->assertJsonPath('taken.sent_late', '2026-09-07T08:00:00+00:00');

        $this->inSchool($this->school, fn () => $this->assertSame(1, AttendanceSession::query()->count()));
    }

    public function test_a_late_list_does_not_let_other_teachers_in(): void
    {
        // Sent late only helps the list's own teacher; others are still kept out.
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->save(self::YESTERDAY, ['Amina' => 'absent', 'Brian' => 'present'],
            ['client_id' => (string) Str::uuid(), 'base_version' => 0, 'saved_at' => '2026-09-07T08:00:00Z'])->assertNotFound();
        $this->inSchool($this->school, fn () => $this->assertSame(0, AttendanceSession::query()->count()));
    }

    public function test_saving_the_same_marks_again_changes_nothing(): void
    {
        $marks = ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'present'];
        $this->save(self::TODAY, $marks)->assertOk();
        $this->save(self::TODAY, $marks)->assertOk()->assertJsonPath('taken.version', 1);

        $this->inSchool($this->school, function (): void {
            $this->assertSame(0, ActivityEntry::query()->where('action', 'attendance.changed')->count());
            $this->assertSame(1, AttendanceAlert::query()->count());
        });
    }

    public function test_per_lesson_attendance_follows_the_timetable_and_cover_teachers(): void
    {
        $subject = (string) $this->postJson('/api/v1/academic/subjects', ['name' => 'Mathematics', 'code' => 'MATH'])->assertCreated()->json('id');
        $this->putJson("/api/v1/academic/classes/$this->class/subjects", ['subjects' => [['subject' => $subject, 'is_elective' => false, 'periods_per_week' => 5]]])->assertOk();
        $bells = $this->postJson('/api/v1/timetable/bells', ['name' => 'Day', 'weekdays' => [1, 2, 3, 4, 5]])->assertCreated()->json('id');
        $p1 = (string) $this->postJson("/api/v1/timetable/bells/$bells/periods", ['name' => 'P1', 'starts_at' => '08:00', 'ends_at' => '08:40'])->json('period');
        $p2 = (string) $this->postJson("/api/v1/timetable/bells/$bells/periods", ['name' => 'P2', 'starts_at' => '08:40', 'ends_at' => '09:20'])->json('period');
        $lesson = fn (string $period, User $teacher): string => (string) $this->postJson('/api/v1/timetable/entries', [
            'section' => $this->section, 'weekday' => 2, 'period' => $period, 'subject' => $subject, 'teacher' => $this->membership($teacher),
        ])->assertCreated()->json('id');
        $first = $lesson($p1, $this->otherTeacher);
        $second = $lesson($p2, $this->otherTeacher);

        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertOk();
        $this->sheet(self::TODAY)->assertJsonPath('closed', 'wrong_mode');
        $this->sheet(self::TODAY, $first)->assertJsonPath('closed', null)->assertJsonPath('lesson.subject', 'Mathematics');
        $this->sheet(self::YESTERDAY, $first)->assertJsonPath('closed', 'wrong_lesson'); // Monday: not this lesson's day

        // The lesson's teacher takes it (the class teacher does not teach it).
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'], ['lesson' => $first])->assertOk();
        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'absent', 'Brian' => 'present', 'Chebet' => 'present'], ['lesson' => $first])->assertForbidden();

        // Today the class teacher covers lesson 2; its own teacher may no longer take it.
        $this->switchTo($this->owner)->fromApp();
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $second, 'date' => self::TODAY, 'substitute' => $this->membership($this->classTeacher)])->assertSuccessful();
        $this->switchTo($this->otherTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present'], ['lesson' => $second])->assertNotFound();
        $this->switchTo($this->classTeacher)->fromApp();
        $this->save(self::TODAY, ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'present'], ['lesson' => $second])->assertOk();

        // Two lessons, two lists.
        $this->assertSame([0, 0], $this->inSchool($this->school, fn () => [
            AttendanceSession::query()->where('slot', 0)->count(), AttendanceSession::query()->whereNull('subject_id')->count(),
        ]));
        $this->assertSame(2, $this->inSchool($this->school, fn () => AttendanceSession::query()->count()));

        // A cancelled lesson has no attendance.
        $this->switchTo($this->owner)->fromApp();
        $this->putJson('/api/v1/timetable/substitutions', ['lesson' => $first, 'date' => self::TODAY, 'substitute' => null])->assertSuccessful();
        $this->sheet(self::TODAY, $first)->assertJsonPath('closed', 'cancelled');
    }

    public function test_per_lesson_needs_the_timetable(): void
    {
        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'timetable', false);
        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertJsonValidationErrors('mode');

        // Chosen while the timetable was on, then the timetable is turned off: back to daily.
        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'timetable', true);
        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertOk();
        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'timetable', false);
        $this->sheet(self::TODAY)->assertJsonPath('mode', 'daily')->assertJsonPath('closed', null);
    }
}
