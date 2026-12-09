<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\StatFreshDay;
use App\Models\User;
use App\Stats\Stats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Stats\AttendanceStats;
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

        // Dashboards count the same way: one mark a day per student, the most serious one (today is counted live).
        $this->assertSame(['absent' => 1, 'late' => 1, 'present' => 1], $this->dayTotals('2026-09-08', '2026-09-08')['2026-09-08']);
    }

    /**
     * Dashboard totals of the class per day: day => kind => students.
     *
     * @return array<string, array<string, int>>
     */
    private function dayTotals(string $from, string $to): array
    {
        return $this->inSchool($this->school, function () use ($from, $to): array {
            $section = 'section:'.Section::query()->where('ulid', $this->section)->value('id');
            $days = [];

            $all = app(Stats::class)->daily(AttendanceStats::KEY, $from, $to);

            foreach (app(Stats::class)->daily(AttendanceStats::KEY, $from, $to, [$section]) as $row) {
                $this->assertSame($section, $row['dim']);
                $days[$row['on_date']][$row['metric']] = $row['value'];
            }

            // One class with one section: the class and whole-school totals are the same numbers.
            $class = 'class:'.Section::query()->where('ulid', $this->section)->value('class_id');
            foreach ([$class, ''] as $dim) {
                $same = array_values(array_filter($all, fn (array $r): bool => $r['dim'] === $dim));
                $mine = array_values(array_filter($all, fn (array $r): bool => $r['dim'] === $section));
                $this->assertSame(array_map(fn (array $r): array => [$r['on_date'], $r['metric'], $r['value']], $mine),
                    array_map(fn (array $r): array => [$r['on_date'], $r['metric'], $r['value']], $same), "Totals of [$dim]");
            }

            return array_map(function (array $kinds): array {
                ksort($kinds);

                return $kinds;
            }, $days);
        });
    }

    /**
     * @return array<string, array<string, mixed>> key => widget
     */
    private function dashboard(): array
    {
        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'))
            ->filter(fn (array $w): bool => str_starts_with($w['key'], 'attendance.'))->keyBy('key')->all();
    }

    public function test_the_dashboard_shows_attendance_to_leaders_and_to_teachers_for_their_classes(): void
    {
        $boxes = $this->dashboard();
        $this->assertSame(['attendance.today', 'attendance.trend', 'attendance.classes'], array_keys($boxes));
        $this->assertSame([
            ['label' => 'attendance.dash.taken', 'value' => 0, 'of' => 1, 'unit' => 'count', 'link' => '/attendance'],
            ['label' => 'attendance.dash.rate', 'value' => null, 'unit' => 'percent'],
            ['label' => 'attendance.dash.absent', 'value' => 0, 'unit' => 'count', 'tone' => 'good'],
            ['label' => 'attendance.dash.late', 'value' => 0, 'unit' => 'count', 'tone' => 'good'],
        ], $boxes['attendance.today']['items']);
        $this->assertFalse($boxes['attendance.today']['closed']);

        // School days from the start of the year (1 Sep): not the holiday (3 Sep) or the weekend; today has no marks yet.
        $this->assertSame('attendance.dash.trendSchool', $boxes['attendance.trend']['title']);
        $this->assertSame(['2026-09-01', '2026-09-02', '2026-09-04', '2026-09-07', '2026-09-08'], $boxes['attendance.trend']['labels']);
        $this->assertSame([50, 100, 100, 66.7, null], $boxes['attendance.trend']['series'][0]['values']);
        // Per class: 5 present + 1 late of 8 counted (excused left out) = 75%.
        $this->assertSame(['attendance.dash.byClass', ['Grade 1'], [75]],
            [$boxes['attendance.classes']['title'], $boxes['attendance.classes']['labels'], $boxes['attendance.classes']['series'][0]['values']]);

        // Today taken: counted live.
        $this->take('2026-09-08', ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'late']);
        $today = $this->dashboard()['attendance.today']['items'];
        $this->assertSame([1, 1, 66.7, 1, 1], [$today[0]['value'], $today[0]['of'], $today[1]['value'], $today[2]['value'], $today[3]['value']]);
        $this->assertSame(['bad', 'warn'], [$today[2]['tone'], $today[3]['tone']]);

        // The class teacher: her own section, by name.
        $this->switchTo($this->classTeacher)->fromApp();
        $boxes = $this->dashboard();
        $this->assertSame(['attendance.dash.trendMine', 'attendance.dash.bySection', ['Grade 1 A']],
            [$boxes['attendance.trend']['title'], $boxes['attendance.classes']['title'], $boxes['attendance.classes']['labels']]);

        // Staff who teach the class but may not take attendance (an accountant who also teaches): none.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->inSchool($this->school, fn () => TeacherAssignment::query()->create([
            'membership_id' => Membership::query()->where('user_id', $accountant->id)->value('id'),
            'section_id' => Section::query()->where('ulid', $this->section)->value('id'), 'subject_id' => null,
        ]));
        $this->switchTo($accountant)->fromApp();
        $this->assertSame([], $this->dashboard());

        // A teacher with no class, a parent: no attendance boxes.
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertSame([], $this->dashboard());
        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function insights(): array
    {
        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('widgets'))->firstWhere('key', 'core.insights')['rows'] ?? [];
    }

    public function test_insights_count_students_below_80_percent_with_enough_days(): void
    {
        // Amina: absent 1 and 2 Sep, excused 4 Sep, present 7 Sep and today: 2 of 4 counted days, not enough
        // to judge (her excused day is not a day there). Brian: absent 1 Sep, present 2, 4, 7 and today: 4 of 5 = 80%.
        $this->take('2026-09-01', ['Amina' => 'absent', 'Brian' => 'absent']);
        $this->take('2026-09-02', ['Amina' => 'absent', 'Brian' => 'present']);
        $this->take('2026-09-08', ['Amina' => 'present', 'Brian' => 'present', 'Chebet' => 'present']);
        $this->assertSame([], $this->insights());

        // Brian absent today: 3 of 5 = 60%. Chebet has only 2 days.
        $this->take('2026-09-08', ['Amina' => 'present', 'Brian' => 'absent', 'Chebet' => 'absent']);
        $line = fn (string $label, int $count): array => ['label' => $label, 'params' => ['count' => $count, 'percent' => 80], 'tone' => 'bad', 'link' => '/attendance'];
        $this->assertSame([$line('attendance.insight.lowSchool', 1)], $this->insights());

        // Another section with a student away every day: the school counts 2, Amina's class teacher still 1.
        $class = $this->inSchool($this->school, fn () => (string) Section::query()->where('ulid', $this->section)->first()?->schoolClass?->ulid);
        $other = (string) $this->postJson("/api/v1/academic/classes/$class/sections", ['name' => 'B'])->assertCreated()->json('id');
        $dawit = (string) $this->postJson('/api/v1/students', ['first_name' => 'Dawit', 'last_name' => 'Otieno', 'gender' => 'male',
            'date_of_birth' => '2019-03-02', 'admitted_on' => '2026-09-01', 'section' => $other])->assertCreated()->json('id');
        foreach (['2026-09-01', '2026-09-02', '2026-09-04', '2026-09-07', '2026-09-08'] as $day) {
            $this->putJson('/api/v1/attendance/sheet', ['section' => $other, 'date' => $day,
                'marks' => [['student' => $dawit, 'status' => $this->statuses['absent']]]])->assertOk();
        }
        // Her class teacher first, then the owner: each keeps their own counts (never the other's).
        $this->switchTo($this->classTeacher)->fromApp();
        $this->assertSame([$line('attendance.insight.lowMine', 1)], $this->insights());
        $this->switchTo($this->owner)->fromApp();
        $this->assertSame([$line('attendance.insight.lowSchool', 2)], $this->insights());
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertSame([], $this->insights());
    }

    public function test_a_mark_that_changes_meaning_is_counted_again_on_every_day(): void
    {
        // A school mark "Field trip" counted as present, used on 2 Sep; the day is then kept.
        $trip = (string) $this->postJson('/api/v1/attendance/statuses', ['name' => 'Field trip', 'code' => 'FT', 'color' => 'blue', 'counts_as' => 'present'])
            ->assertCreated()->json('id');
        $this->statuses['trip'] = $trip;
        $this->take('2026-09-02', ['Amina' => 'trip', 'Brian' => 'present']);
        $this->assertSame(['present' => 2], $this->dayTotals('2026-09-01', '2026-09-08')['2026-09-02']);

        // The school decides a field trip counts as excused: the kept day follows.
        $this->patchJson("/api/v1/attendance/statuses/$trip", ['counts_as' => 'excused'])->assertOk();
        $this->assertSame(['excused' => 1, 'present' => 1], $this->dayTotals('2026-09-01', '2026-09-08')['2026-09-02']);

        // A new colour changes nothing that is counted: days stay kept.
        $this->patchJson("/api/v1/attendance/statuses/$trip", ['color' => 'green'])->assertOk();
        $this->inSchool($this->school, fn () => $this->assertSame(7, StatFreshDay::query()->where('source', 'attendance')->count()));
    }

    public function test_the_attendance_by_class_report_and_its_files(): void
    {
        $report = $this->getJson('/api/v1/reports/attendance.classes?from=2026-09-01&to=2026-09-08')->assertOk();
        // Present 5, late 1 (Amina 2 Sep), absent 2 (Brian 1 Sep, Chebet 7 Sep), excused 1: rate (5 + 1) / 8 = 75%.
        $this->assertSame([['Grade 1 A', '5', '1', '2', '1', '75%']], $report->json('rows'));
        $this->assertSame(['Total', '5', '1', '2', '1', '75%'], $report->json('totals'));
        $csv = (string) $this->get('/api/v1/reports/attendance.classes/download?format=csv&from=2026-09-01&to=2026-09-08')->assertOk()->getContent();
        $this->assertStringContainsString("\"Grade 1 A\",5,1,2,1,75\n", $csv);

        // The class teacher has no "manage attendance" right: not this report.
        $this->switchTo($this->classTeacher)->fromApp();
        $this->getJson('/api/v1/reports/attendance.classes?from=2026-09-01&to=2026-09-08')->assertNotFound();
    }

    public function test_dashboard_day_totals_match_the_reports_and_follow_changes(): void
    {
        $expected = [
            '2026-09-01' => ['absent' => 1, 'present' => 1],
            '2026-09-02' => ['late' => 1, 'present' => 1],
            '2026-09-04' => ['excused' => 1, 'present' => 1],
            '2026-09-07' => ['absent' => 1, 'present' => 2],
        ];
        $this->assertSame($expected, $this->dayTotals('2026-09-01', '2026-09-08'));
        $this->assertSame(['present' => 1, 'excused' => 0, 'late' => 0, 'absent' => 1],
            $this->getJson("/api/v1/attendance/month?section=$this->section&from=2026-09-01&to=2026-09-30")->json('day_totals.2026-09-01'));

        // A past day is corrected: the dashboard follows at once.
        $this->take('2026-09-02', ['Amina' => 'present', 'Brian' => 'absent']);
        $expected['2026-09-02'] = ['absent' => 1, 'present' => 1];
        $this->assertSame($expected, $this->dayTotals('2026-09-01', '2026-09-08'));

        // Today is live; gate scans alone (a list nobody saved yet) do not count, as in the reports.
        $this->inSchool($this->school, fn () => AttendanceSession::query()->where('on_date', '2026-09-07')->update(['version' => 0]));
        $this->assertSame($expected, $this->dayTotals('2026-09-01', '2026-09-08'), 'A bulk change without events waits for the nightly recount.');
        $this->artisan('stats:recount')->assertSuccessful();
        unset($expected['2026-09-07']);
        $this->assertSame($expected, $this->dayTotals('2026-09-01', '2026-09-08'));
        $this->take('2026-09-08', ['Amina' => 'late', 'Brian' => 'present', 'Chebet' => 'present']);
        $this->assertSame(['late' => 1, 'present' => 2], $this->dayTotals('2026-09-08', '2026-09-08')['2026-09-08']);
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
