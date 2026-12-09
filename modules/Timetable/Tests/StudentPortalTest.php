<?php

declare(strict_types=1);

namespace Modules\Timetable\Tests;

use App\Access\DefaultRoles;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentSubject;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

/** The student's own page: today's lessons and the week, without electives they do not take (Phase 6 step 6). */
final class StudentPortalTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $amina;

    private User $mother;

    /** @var array<string, Student> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 20 October 2026 (weekday 2).
        $this->travelTo(CarbonImmutable::parse('2026-10-20 07:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'week_start' => 1, 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->amina = $this->withRole($this->school, DefaultRoles::STUDENT, User::factory()->create(['name' => 'Amina Otieno']));
        $this->mother = $this->withRole($this->school, DefaultRoles::PARENT);

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $class = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $section = Section::factory()->create(['class_id' => $class->id, 'name' => 'A']);
            $maths = Subject::factory()->create(['name' => 'Mathematics']);
            $french = Subject::factory()->create(['name' => 'French']);
            $music = Subject::factory()->create(['name' => 'Music']);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $maths->id, 'is_elective' => false]);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $french->id, 'is_elective' => true]);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $music->id, 'is_elective' => true]);
            $bells = BellSchedule::factory()->create();
            $first = Period::factory()->create(['bell_schedule_id' => $bells->id, 'name' => 'P1', 'starts_at' => '08:00', 'ends_at' => '08:40']);
            $second = Period::factory()->create(['bell_schedule_id' => $bells->id, 'name' => 'P2', 'starts_at' => '08:40', 'ends_at' => '09:20']);
            $third = Period::factory()->create(['bell_schedule_id' => $bells->id, 'name' => 'P3', 'starts_at' => '09:30', 'ends_at' => '10:10']);

            // Tuesday: Music (not taken), French (taken), Mathematics — saved out of order on purpose.
            foreach ([[$third, $maths], [$first, $music], [$second, $french]] as [$period, $subject]) {
                TimetableEntry::factory()->create(['academic_year_id' => $year->id, 'section_id' => $section->id, 'weekday' => 2,
                    'period_id' => $period->id, 'subject_id' => $subject->id]);
            }

            TimetableEntry::factory()->create(['academic_year_id' => $year->id, 'section_id' => $section->id, 'weekday' => 3,
                'period_id' => $first->id, 'subject_id' => $maths->id]);

            foreach (['Amina' => $this->amina->id, 'Brian' => null] as $name => $user) {
                $student = Student::factory()->create(['first_name' => $name, 'last_name' => 'Otieno', 'user_id' => $user]);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                $this->students[$name] = $student;
            }

            StudentSubject::factory()->create(['student_id' => $this->students['Amina']->id, 'subject_id' => $french->id, 'academic_year_id' => $year->id]);
            StudentGuardian::factory()->create(['student_id' => $this->students['Amina']->id,
                'guardian_id' => Guardian::factory()->create(['user_id' => $this->mother->id])->id]);
        });
    }

    public function test_the_student_sees_todays_lessons_and_the_week_but_not_fees(): void
    {
        $this->actingAs($this->amina)->fromApp();
        $page = $this->getJson('/api/v1/portal/me')->assertOk()->json();
        $this->assertSame('Grade 7 A', $page['student']['place']);
        $keys = array_column($page['cards'], 'key');
        $this->assertContains('timetable.today', $keys);
        $this->assertContains('attendance.child', $keys);
        $this->assertNotContains('fees.child', $keys, 'Students do not see fees (brief).');
        $today = collect($page['cards'])->firstWhere('key', 'timetable.today');
        $this->assertSame(['08:40 · French', '09:30 · Mathematics'], array_column($today['lines'] ?? [], 'value'));

        $week = $this->getJson('/api/v1/timetable/portal/'.$this->students['Amina']->ulid)->assertOk()->json('days');
        $this->assertSame([1, 2, 3, 4, 5], array_column($week, 'weekday'));
        $this->assertSame(['Mathematics'], array_column($week[2]['lessons'], 'subject'));

        // Own data only; fees pages are for parents.
        $this->getJson('/api/v1/timetable/portal/'.$this->students['Brian']->ulid)->assertNotFound();
        $this->getJson('/api/v1/attendance/portal/'.$this->students['Amina']->ulid)->assertOk();
        $this->getJson('/api/v1/attendance/portal/'.$this->students['Brian']->ulid)->assertNotFound();
        $this->getJson('/api/v1/exams/portal/'.$this->students['Amina']->ulid)->assertOk();
        $this->getJson('/api/v1/fees/portal/'.$this->students['Amina']->ulid)->assertForbidden();
        $this->getJson('/api/v1/portal')->assertForbidden();
    }

    public function test_a_weekend_day_and_who_else_may_look(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-24 09:00:00', 'Africa/Nairobi'));
        $this->actingAs($this->amina)->fromApp();
        $today = collect($this->getJson('/api/v1/portal/me')->json('cards'))->firstWhere('key', 'timetable.today');
        $this->assertSame([['label' => 'timetable.portal.today', 'value_key' => 'timetable.portal.none', 'tone' => 'muted']], $today['lines'] ?? null);

        // The parent sees the week too; another member does not.
        $this->switchTo($this->mother)->fromApp();
        $this->getJson('/api/v1/timetable/portal/'.$this->students['Amina']->ulid)->assertOk();
        $this->getJson('/api/v1/portal/me')->assertForbidden();
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->getJson('/api/v1/timetable/portal/'.$this->students['Amina']->ulid)->assertNotFound();
    }
}
