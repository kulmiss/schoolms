<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $classTeacher;

    private string $section;

    /** @var array<string, string> */
    private array $students = [];

    /** @var array<string, string> */
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-08 15:00:00', 'Africa/Nairobi')); // Tuesday
        $this->school = $this->makeSchool([
            'timezone' => 'Africa/Nairobi', 'weekend_days' => [0, 6], 'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->classTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($this->owner)->fromApp();

        $year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated()->json('id');
        $this->postJson("/api/v1/academic/years/$year/terms", ['name' => 'Term 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-04'])->assertCreated();
        $this->postJson("/api/v1/academic/years/$year/terms", ['name' => 'Term 2', 'starts_on' => '2026-09-05', 'ends_on' => '2026-12-18'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->section = (string) $class['sections'][0]['id'];
        $teacher = $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $this->classTeacher->id)->value('ulid'));
        $this->putJson("/api/v1/academic/sections/$this->section", ['name' => 'A', 'class_teacher' => $teacher])->assertOk();
        $this->postJson('/api/v1/calendar/holidays', ['name' => 'Founders day', 'starts_on' => '2026-09-03', 'ends_on' => '2026-09-03'])->assertCreated();

        foreach (['Amina' => '2026-09-01', 'Brian' => '2026-09-01', 'Chebet' => '2026-09-07'] as $name => $from) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02', 'admitted_on' => $from, 'section' => $this->section,
            ])->assertCreated()->json('id');
        }

        $this->statuses = collect($this->getJson('/api/v1/attendance/statuses')->json('data'))->pluck('id', 'key')->all();

        // The office fills in the past days (holiday 3 Sep, weekend 5-6 Sep; today not taken yet).
        $this->take('2026-09-01', ['Amina' => 'present', 'Brian' => 'absent']);
        $this->take('2026-09-02', ['Amina' => 'late', 'Brian' => 'present']);
        $this->take('2026-09-04', ['Amina' => 'excused', 'Brian' => 'present']);
        $this->take('2026-09-07', ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'absent']);
    }

    /**
     * @param  array<string, string>  $marks
     */
    private function take(string $date, array $marks): void
    {
        $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => $date, 'marks' => array_map(
            fn (string $name, string $kind): array => ['student' => $this->students[$name], 'status' => $this->statuses[$kind]],
            array_keys($marks), array_values($marks),
        )])->assertOk();
    }

    public function test_a_class_month_counts_each_school_day_once(): void
    {
        $month = $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->assertOk();
        $this->assertSame(['2026-09-01', '2026-09-02', '2026-09-04', '2026-09-07', '2026-09-08'], $month->json('days'));

        $rows = collect($month->json('students'))->keyBy('name');
        $this->assertSame(['P', 'L', 'E', 'P', null], array_map(fn ($c) => is_array($c) ? $c['code'] : $c, array_values($rows['Amina Otieno']['cells'])));
        $this->assertSame(['out', 'out', 'out', 'A', null], array_map(fn ($c) => is_array($c) ? $c['code'] : $c, array_values($rows['Chebet Otieno']['cells'])));
        $this->assertSame(['present' => 2, 'absent' => 0, 'late' => 1, 'excused' => 1, 'days' => 4, 'rate' => 100], $rows['Amina Otieno']['totals']);
        $this->assertSame(['present' => 3, 'absent' => 1, 'late' => 0, 'excused' => 0, 'days' => 4, 'rate' => 75], $rows['Brian Otieno']['totals']);
        $this->assertSame(['present' => 1, 'excused' => 0, 'late' => 0, 'absent' => 1], $month->json('day_totals.2026-09-01'));

        $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-11-30")->assertJsonValidationErrors('to');
    }

    public function test_a_students_year_shows_terms_and_the_days_missed(): void
    {
        $report = $this->getJson("/api/v1/attendance/students/{$this->students['Amina']}")->assertOk()->json('report');
        $this->assertSame(['present' => 2, 'absent' => 0, 'late' => 1, 'excused' => 1, 'days' => 4, 'rate' => 100], $report['totals']);
        $this->assertSame(['Term 1', 'Term 2'], array_column($report['terms'], 'name'));
        $this->assertSame(3, $report['terms'][0]['totals']['days']);
        $this->assertSame(1, $report['terms'][1]['totals']['present']);
        $this->assertSame([['2026-09-04', 'excused'], ['2026-09-02', 'late']], array_map(fn (array $d): array => [$d['date'], $d['kind']], $report['days']));

        $this->assertSame(['present' => 3, 'absent' => 1, 'late' => 0, 'excused' => 0, 'days' => 4, 'rate' => 75],
            $this->getJson("/api/v1/attendance/students/{$this->students['Brian']}")->json('report.totals'));
    }

    public function test_with_lessons_the_most_serious_mark_of_the_day_counts(): void
    {
        $subject = (string) $this->postJson('/api/v1/academic/subjects', ['name' => 'Mathematics', 'code' => 'MATH'])->json('id');
        $classId = $this->getJson('/api/v1/academic/classes')->json('data.0.id');
        $this->putJson("/api/v1/academic/classes/$classId/subjects", ['subjects' => [['subject' => $subject, 'is_elective' => false]]])->assertOk();
        $bells = $this->postJson('/api/v1/timetable/bells', ['name' => 'Day', 'weekdays' => [1, 2, 3, 4, 5]])->json('id');
        $lessons = [];
        foreach ([['P1', '08:00', '08:40'], ['P2', '08:40', '09:20']] as [$name, $from, $to]) {
            $period = $this->postJson("/api/v1/timetable/bells/$bells/periods", ['name' => $name, 'starts_at' => $from, 'ends_at' => $to])->json('period');
            $lessons[] = (string) $this->postJson('/api/v1/timetable/entries', ['section' => $this->section, 'weekday' => 2, 'period' => $period, 'subject' => $subject])->assertCreated()->json('id');
        }
        $this->putJson('/api/v1/attendance/settings', ['mode' => 'period'])->assertOk();

        foreach ([['present', 'present'], ['absent', 'late']] as $i => [$amina, $brian]) {
            $this->putJson('/api/v1/attendance/sheet', ['section' => $this->section, 'date' => '2026-09-08', 'lesson' => $lessons[$i], 'marks' => [
                ['student' => $this->students['Amina'], 'status' => $this->statuses[$amina]],
                ['student' => $this->students['Brian'], 'status' => $this->statuses[$brian]],
                ['student' => $this->students['Chebet'], 'status' => $this->statuses['present']],
            ]])->assertOk();
        }

        $rows = collect($this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-08&to=2026-09-08")->json('students'))->keyBy('name');
        $this->assertSame('A', $rows['Amina Otieno']['cells']['2026-09-08']['code']);
        $this->assertSame('L', $rows['Brian Otieno']['cells']['2026-09-08']['code']);
        $this->assertSame(1, $rows['Amina Otieno']['totals']['days']);

        $day = collect($this->getJson('/api/v1/attendance/day?date=2026-09-08')->assertOk()->json('data'))->firstWhere('section.label', 'Grade 1 A');
        $this->assertSame(['planned' => 2, 'taken' => 2], $day['lessons']);
    }

    public function test_the_csv_opens_in_excel_and_cannot_run_formulas(): void
    {
        $this->postJson('/api/v1/students', [
            'first_name' => '=HYPERLINK("x")', 'last_name' => 'Test', 'gender' => 'male', 'date_of_birth' => '2019-03-02', 'admitted_on' => '2026-09-01', 'section' => $this->section,
        ])->assertCreated();

        $csv = $this->get("/api/v1/attendance/month.csv?section=$this->section&from=2026-09-01&to=2026-09-30")->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Name,Number,01/09,02/09,04/09,07/09,08/09,Present,Absent,Late,Excused,", $csv);
        $this->assertMatchesRegularExpression('/\n"Amina Otieno",[A-Z0-9]+-2026-0001,P,L,E,P,,2,0,1,1,100\n/', $csv);
        $this->assertMatchesRegularExpression('/\n"Chebet Otieno",[A-Z0-9]+-2026-0003,-,-,-,A,,0,1,0,0,0\n/', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_the_office_sees_which_classes_took_attendance_today(): void
    {
        $this->getJson('/api/v1/attendance/day')->assertOk()->assertJsonPath('date', '2026-09-08')
            ->assertJsonPath('data.0.taken', false)->assertJsonPath('data.0.class_teacher', $this->classTeacher->name);
        $this->take('2026-09-08', ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'late']);
        $this->getJson('/api/v1/attendance/day')->assertJsonPath('data.0.taken', true)->assertJsonPath('data.0.counts.late', 1);
        $this->getJson('/api/v1/attendance/day?date=2026-09-03')->assertJsonPath('open', false)->assertJsonPath('data.0.open', false);
    }

    public function test_reports_follow_the_same_rights_as_the_lists(): void
    {
        // The class teacher sees her class and its students.
        $this->switchTo($this->classTeacher)->fromApp();
        $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->assertOk();
        $this->getJson("/api/v1/attendance/students/{$this->students['Amina']}")->assertOk();
        $this->getJson('/api/v1/attendance/day')->assertForbidden();

        // Another teacher does not.
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->assertNotFound();
        $this->getJson("/api/v1/attendance/students/{$this->students['Amina']}")->assertNotFound();

        // Another school does not.
        $this->switchTo($this->withRole($this->makeSchool(), DefaultRoles::OWNER))->fromApp();
        $this->getJson("/api/v1/attendance/students/{$this->students['Amina']}")->assertNotFound();
        $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->assertNotFound();
    }

    public function test_the_day_overview_does_not_ask_the_database_once_per_class(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/attendance/day?date=2026-09-07')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $few = $queries();

        // Five more classes, each with attendance taken.
        $classId = (string) $this->getJson('/api/v1/academic/classes')->json('data.0.id');
        for ($i = 0; $i < 5; $i++) {
            $section = (string) $this->postJson("/api/v1/academic/classes/$classId/sections", ['name' => "X$i"])->assertCreated()->json('id');
            $this->putJson('/api/v1/attendance/sheet', ['section' => $section, 'date' => '2026-09-07', 'marks' => []])->assertOk();
        }

        $this->assertSame($few, $queries());
    }

    public function test_reports_never_join_marks_to_the_statuses_table(): void
    {
        // On a big school the join lets the database walk every mark of a status (seconds).
        // Statuses are a short list, so they are matched in PHP instead.
        $student = $this->students['Amina'];
        $sqls = [];
        DB::listen(function ($query) use (&$sqls): void {
            $sqls[] = str_replace(['`', '"'], '', $query->sql); // the same text on SQLite and MySQL
        });

        $this->getJson("/api/v1/attendance/students/$student")->assertOk()->assertJsonPath('report.totals.late', 1);
        $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->assertOk()
            ->assertJsonPath('day_totals.2026-09-01.absent', 1);
        $this->getJson('/api/v1/attendance/day?date=2026-09-07')->assertOk()->assertJsonPath('data.0.counts.absent', 1);
        $this->getJson("/api/v1/attendance/sheet?section=$this->section&date=2026-09-07")->assertOk()->assertJsonPath('taken.counts.present', 2);
        $this->actingAs($this->classTeacher);
        $this->getJson('/api/v1/attendance/today')->assertOk();

        $joins = array_filter($sqls, fn (string $sql): bool => str_contains($sql, 'attendance_records') && str_contains($sql, 'join attendance_statuses'));
        $this->assertSame([], array_values($joins));
        $this->assertNotEmpty(array_filter($sqls, fn (string $sql): bool => str_contains($sql, 'from attendance_records')));
    }
}
