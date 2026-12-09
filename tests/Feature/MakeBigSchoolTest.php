<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MakeBigSchoolTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_it_makes_a_big_school_with_every_student_in_a_class_and_marked_each_day(): void
    {
        $this->artisan('demo:big-school', ['--students' => 85, '--days' => 3])
            ->expectsOutputToContain('85 students in 3 classes')
            ->expectsOutputToContain('255 attendance marks')
            ->assertSuccessful();

        $school = School::query()->where('code', 'BIG')->firstOrFail();
        $this->assertTrue($school->is_demo);
        $this->assertSame(85, DB::table('students')->where('school_id', $school->id)->count());
        $this->assertSame(85, DB::table('enrollments')->where('school_id', $school->id)->count());
        $this->assertSame(9, DB::table('attendance_sessions')->where('school_id', $school->id)->count());
        $this->assertSame(255, DB::table('attendance_records')->where('school_id', $school->id)->count());
        // No class is left empty, and none is over 40.
        $sizes = DB::table('enrollments')->where('school_id', $school->id)->groupBy('section_id')->selectRaw('count(*) as n')->pluck('n')->map(fn ($n) => (int) $n)->sort()->values()->all();
        $this->assertSame([5, 40, 40], $sizes);
        // Every mark belongs to the big school's own sessions.
        $this->assertSame(0, DB::table('attendance_records')->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereColumn('attendance_sessions.school_id', '!=', 'attendance_records.school_id')->count());
    }

    public function test_it_refuses_to_run_twice(): void
    {
        $this->artisan('demo:big-school', ['--students' => 5, '--days' => 1])->assertSuccessful();
        $this->artisan('demo:big-school', ['--students' => 5, '--days' => 1])
            ->expectsOutputToContain('exists already')
            ->assertFailed();
    }

    public function test_it_refuses_on_a_real_server(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('demo:big-school', ['--students' => 5, '--days' => 1])
            ->expectsOutputToContain('Only on a local machine')
            ->assertFailed();

        $this->assertFalse(School::query()->where('code', 'BIG')->exists());
    }
}
