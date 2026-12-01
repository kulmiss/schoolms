<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Activity\ChainVerifier;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Family;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentMedical;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;
use RuntimeException;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_three_complete_demo_schools_once(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $schools = School::query()->with('plan')->orderBy('id')->get();
        $this->assertSame(DemoSeeder::SCHOOLS, $schools->pluck('code')->all());
        $expected = [
            // code => [plan, active, alumni, left, sections, branches]
            'DEMO' => ['pro', 822, 30, 8, 27, 2],
            'HOPE' => ['pro', 444, 20, 6, 12, 1],
            'SKILL' => ['basic', 211, 10, 4, 11, 1],
        ];

        foreach ($schools as $school) {
            [$plan, $active, $alumni, $left, $sections, $branches] = $expected[$school->code];
            $this->assertTrue($school->is_demo);
            $this->assertSame($plan, $school->plan?->key);
            $this->assertNotNull($school->setup_completed_at);
            $this->assertLessThanOrEqual($school->plan?->max_students ?? PHP_INT_MAX, $active, 'plan limit');

            $this->inSchool($school, function () use ($school, $active, $alumni, $left, $sections, $branches): void {
                $this->assertSame(['active' => $active, 'alumni' => $alumni, 'left' => $left], Student::query()->selectRaw('status, count(*) as n')
                    ->groupBy('status')->orderBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n)->all());
                $this->assertSame($sections, Section::query()->count());
                $this->assertSame($branches, Branch::query()->count());

                // Last year archived, this year current, both with terms.
                $years = AcademicYear::query()->orderBy('starts_on')->get();
                $this->assertCount(2, $years);
                $this->assertNotNull($years[0]->archived_at);
                $this->assertTrue($years[1]->is_current);
                $this->assertSame(0, $years->filter(fn (AcademicYear $y): bool => Term::query()->where('academic_year_id', $y->id)->doesntExist())->count());

                // Every active student sits in one section now; families, guardians and medical notes exist.
                $this->assertSame($active, Enrollment::query()->whereNull('ends_on')->distinct()->count('student_id'));
                $this->assertGreaterThan(0, Family::query()->has('students', '>=', 2)->count(), 'siblings');
                $this->assertSame(0, Student::query()->whereNotIn('id', StudentGuardian::query()->select('student_id'))->count(), 'everyone has a contact');
                $this->assertGreaterThan(0, StudentMedical::query()->where('has_alert', true)->count());

                // Timetable: every section has every lesson, every lesson a teacher, no teacher in two places.
                $this->assertSame(0, Section::query()->whereNotIn('id', TimetableEntry::query()->select('section_id'))->count());
                $this->assertSame(0, TimetableEntry::query()->whereNull('teacher_id')->count());
                $this->assertSame(0, TimetableEntry::query()->whereNotNull('teacher_id')->select('teacher_id', 'weekday', 'period_id')
                    ->groupBy('teacher_id', 'weekday', 'period_id')->havingRaw('count(distinct section_id) > 1')->get()->count());
                $this->assertGreaterThan(0, Substitution::query()->count());

                // Staff records are filled in, not empty.
                $this->assertSame(0, StaffProfile::query()->whereNull('job_title')->count(), "$school->code staff without a job title");
            });

            $this->assertTrue(app(ChainVerifier::class)->verify($school)->ok(), "$school->code activity log");
        }

        // The demo parent sees two children; the Sunrise teacher has lessons.
        $sunrise = $schools[0];
        $this->inSchool($sunrise, function (): void {
            $mary = Guardian::query()->whereNotNull('user_id')->sole();
            $this->assertSame(2, StudentGuardian::query()->where('guardian_id', $mary->id)->count());
            $halima = Membership::query()->whereHas('user', fn ($q) => $q->where('username', 'demo.teacher1'))->sole();
            $this->assertGreaterThan(10, TimetableEntry::query()->where('teacher_id', $halima->id)->count());
            $this->assertTrue(Role::query()->where('name', 'Librarian')->exists());
            $this->assertTrue(Role::query()->onlyTrashed()->where('name', 'Old exam team')->exists());
        });

        // Tests run as "testing", not "local": no Super Admin account is made.
        $this->assertFalse(User::query()->whereNotNull('platform_role')->exists());

        foreach (['demo.teacher1' => 'Halima Noor', 'demo.hope.owner' => 'Hana Tesfaye', 'demo.skills.owner' => 'Hodan Warsame'] as $login => $name) {
            $this->fromApp()->postJson('/api/v1/auth/login', ['login' => $login, 'password' => DemoSeeder::PASSWORD])
                ->assertOk()->assertJsonPath('user.name', $name);
            $this->postJson('/api/v1/auth/logout');
        }
    }

    public function test_it_refuses_to_run_on_a_real_server(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['schoolms.demo_database' => false]);

        $this->expectException(RuntimeException::class);
        // Called directly: "artisan db:seed" in production would stop at its own confirm prompt first.
        $this->app->make(DemoSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_the_demo_database_may_have_it(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['schoolms.demo_database' => true]);

        $this->assertTrue(DemoSeeder::allowed());
    }
}
