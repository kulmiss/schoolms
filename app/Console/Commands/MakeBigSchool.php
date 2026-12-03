<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Schools\SignupService;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoSchoolBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Attendance\Statuses;
use Modules\Calendar\SchoolCalendar;
use Modules\Fees\Models\FeeInstalment;
use Modules\Fees\Models\FeeStructure;
use Modules\Fees\Models\FeeType;
use RuntimeException;

/**
 * A big school for speed tests on this machine only: thousands of students and a school
 * year of daily attendance, written in bulk. Never on a real server (it refuses).
 */
final class MakeBigSchool extends Command
{
    protected $signature = 'demo:big-school
        {--students=10000 : How many students}
        {--days=190 : School days of attendance, up to yesterday}';

    protected $description = 'Make a big test school (local only) to measure speed';

    private const PER_SECTION = 40;

    private const CHUNK = 1000;

    public function handle(SignupService $signup, RoleManager $roles, ActivityLog $activity, CurrentSchool $context): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Only on a local machine.');

            return self::FAILURE;
        }

        if (School::query()->where('code', 'BIG')->exists()) {
            $this->error('The big school exists already. Start again with: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $students = max(1, (int) $this->option('students'));
        $days = max(1, (int) $this->option('days'));
        $started = microtime(true);

        $owner = DemoSchoolBuilder::person('Big School Owner', 'demo.big.owner');
        $teacher = DemoSchoolBuilder::person('Big School Teacher', 'demo.big.teacher');
        $school = $signup->register($owner, [
            'school_name' => 'Big Test School', 'country' => 'KE', 'currency' => 'KES', 'timezone' => 'Africa/Nairobi', 'calendar' => 'gregorian',
        ]);
        $school->forceFill(['code' => 'BIG', 'is_demo' => true, 'plan_id' => Plan::query()->where('key', 'pro')->value('id'), 'setup_completed_at' => now()])->saveQuietly();

        Auth::setUser($owner);
        $activity->as($owner, fn () => $context->runAs($school, function () use ($roles, $owner, $teacher, $students, $days): void {
            $activity = app(ActivityLog::class);
            $activity->quietly(function () use ($roles, $owner, $teacher, $students, $days): void {
                $membership = Membership::query()->create(['user_id' => $teacher->id, 'status' => Membership::STATUS_ACTIVE]);
                $roles->setRoles($membership, [['role' => $roles->roleByKey(DefaultRoles::TEACHER) ?? throw new RuntimeException('No teacher role.'), 'branch' => null]], $owner);

                $calendar = app(SchoolCalendar::class);
                $today = CarbonImmutable::parse($calendar->today());
                $year = AcademicYear::query()->create(['name' => 'Big year', 'starts_on' => $today->subDays(300)->toDateString(), 'ends_on' => $today->addDays(60)->toDateString(), 'is_current' => true]);
                $sections = $this->sections($students, $membership->id);
                $ids = $this->students($students, $year, $sections);
                $this->line(sprintf('  %d students in %d classes', array_sum(array_map('count', $ids)), count($sections)));
                $this->line(sprintf('  %d attendance marks', $this->attendance($year, $sections, $ids, $days, $today)));
                $this->line(sprintf('  %d fees, %d receipts', ...$this->fees($year, $ids, $owner, $today)));
            });
        }));
        Auth::forgetUser();

        $this->info(sprintf('Big school ready in %.0f s. Sign in as demo.big.owner or demo.big.teacher (demo password).', microtime(true) - $started));

        return self::SUCCESS;
    }

    /**
     * @return list<Section>
     */
    private function sections(int $students, int $teacherId): array
    {
        // Just enough classes for everyone (none empty), spread over 12 grades.
        $total = (int) ceil($students / self::PER_SECTION);
        $sections = [];

        for ($grade = 1; $grade <= 12; $grade++) {
            $count = intdiv($total, 12) + ($grade <= $total % 12 ? 1 : 0);

            if ($count === 0) {
                continue;
            }

            $class = SchoolClass::query()->create(['name' => "Grade $grade", 'level' => $grade <= 6 ? 'primary' : 'secondary', 'sort' => $grade * 10]);

            for ($i = 0; $i < $count; $i++) {
                $sections[] = Section::query()->create([
                    'class_id' => $class->id, 'name' => chr(65 + $i % 26).($i >= 26 ? (string) intdiv($i, 26) : ''),
                    'capacity' => self::PER_SECTION, 'class_teacher_id' => $sections === [] ? $teacherId : null,
                ]);
            }
        }

        return $sections;
    }

    /**
     * @param  list<Section>  $sections
     * @return array<int, list<int>> section id => student ids
     */
    private function students(int $count, AcademicYear $year, array $sections): array
    {
        $school = app(CurrentSchool::class)->idOrFail();
        $now = now()->format('Y-m-d H:i:s');
        $names = ['Amina', 'Brian', 'Chebet', 'Dawit', 'Esther', 'Faith', 'Hodan', 'Ian', 'Juma', 'Kevin', 'Liya', 'Mercy'];
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'school_id' => $school, 'ulid' => strtolower((string) Str::ulid()), 'student_no' => sprintf('BIG-%05d', $i),
                'first_name' => $names[$i % 12], 'last_name' => 'Student '.$i, 'gender' => $i % 2 === 0 ? 'female' : 'male',
                'status' => 'active', 'admitted_on' => $year->starts_on->toDateString(), 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('students')->insert($chunk);
        }

        $ids = DB::table('students')->where('school_id', $school)->orderBy('id')->pluck('id')->all();
        $bySection = [];
        $enrollments = [];

        foreach ($ids as $n => $id) {
            $section = $sections[intdiv($n, self::PER_SECTION)];
            $bySection[$section->id][] = (int) $id;
            $enrollments[] = ['school_id' => $school, 'student_id' => $id, 'academic_year_id' => $year->id, 'section_id' => $section->id,
                'starts_on' => $year->starts_on->toDateString(), 'created_at' => $now, 'updated_at' => $now];
        }

        foreach (array_chunk($enrollments, self::CHUNK) as $chunk) {
            DB::table('enrollments')->insert($chunk);
        }

        return $bySection;
    }

    /**
     * Fees in bulk (Phase 5): tuition in three parts for every student (all due by now), and one
     * receipt each for 90% of them (70% paid the first part in full, 20% half of it), oldest first,
     * with numbers from the main branch's counter. The same totals the fee services keep.
     *
     * @param  array<int, list<int>>  $students  section id => student ids
     * @return array{0: int, 1: int} fees, receipts
     */
    private function fees(AcademicYear $year, array $students, User $owner, CarbonImmutable $today): array
    {
        $school = app(CurrentSchool::class)->idOrFail();
        $now = now()->format('Y-m-d H:i:s');
        $by = Membership::query()->where('user_id', $owner->id)->value('id');
        $branch = Branch::query()->where('is_main', true)->firstOrFail();
        $type = FeeType::query()->create(['name' => 'Tuition', 'code' => 'TUI', 'sort' => 1]);
        $part = 1_500_000; // 15,000.00 KES
        // Immutable: each due day is its own date (a shared Carbon would move all three).
        $start = CarbonImmutable::parse($year->starts_on->toDateString());
        $dues = [$start->addDays(7), $start->addDays(120), $start->addDays(240)];
        $instalments = [];

        foreach (Section::query()->whereIn('id', array_keys($students))->distinct()->pluck('class_id') as $classId) {
            $structure = FeeStructure::query()->create(['academic_year_id' => $year->id, 'class_id' => $classId, 'fee_type_id' => $type->id]);

            foreach ($dues as $i => $due) {
                $instalments[$classId][] = FeeInstalment::query()->create(['fee_structure_id' => $structure->id, 'name' => 'Term '.($i + 1),
                    'amount' => $part, 'due_on' => $due->toDateString(), 'sort' => $i + 1]);
            }
        }

        $classOf = Section::query()->whereIn('id', array_keys($students))->pluck('class_id', 'id');
        $charges = [];
        $paidPart = [];
        $n = 0;

        foreach ($students as $sectionId => $ids) {
            foreach ($ids as $student) {
                $n++;
                // 7 in 10 paid the first part, 2 in 10 half of it, 1 in 10 nothing.
                $paid = match (true) {
                    $n % 10 < 7 => $part,
                    $n % 10 < 9 => intdiv($part, 2),
                    default => 0,
                };
                $paidPart[$student] = $paid;

                foreach ($instalments[(int) $classOf[$sectionId]] as $i => $instalment) {
                    $charges[] = ['school_id' => $school, 'ulid' => strtolower((string) Str::ulid()), 'student_id' => $student, 'academic_year_id' => $year->id,
                        'fee_type_id' => $type->id, 'fee_instalment_id' => $instalment->id, 'description' => 'Tuition · '.$instalment->name,
                        'amount' => $part, 'paid' => $i === 0 ? $paid : 0, 'discount' => 0, 'due_on' => $instalment->due_on->toDateString(),
                        'original_due_on' => $instalment->due_on->toDateString(), 'created_by' => $by, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($charges, self::CHUNK) as $chunk) {
            DB::table('student_charges')->insert($chunk);
        }

        $first = DB::table('student_charges')->where('school_id', $school)->whereIn('fee_instalment_id', array_map(fn (array $l): int => $l[0]->id, $instalments))
            ->pluck('id', 'student_id');
        $payments = [];
        $number = 0;

        foreach ($paidPart as $student => $paid) {
            if ($paid === 0) {
                continue;
            }

            $number++;
            $payments[] = ['school_id' => $school, 'ulid' => strtolower((string) Str::ulid()), 'student_id' => $student, 'branch_id' => $branch->id,
                'receipt_no' => sprintf('%s-%06d', $branch->code, $number), 'amount' => $paid, 'balance_after' => 3 * $part - $paid, 'advance' => 0,
                'method' => ['cash', 'mobile', 'bank'][$number % 3], 'reference' => $number % 3 === 0 ? null : 'R'.$number,
                'paid_on' => $today->subDays(1 + $number % 200)->toDateString(), 'received_by' => $by, 'created_at' => $now, 'updated_at' => $now];
        }

        foreach (array_chunk($payments, self::CHUNK) as $chunk) {
            DB::table('payments')->insert($chunk);
        }

        $allocations = DB::table('payments')->where('school_id', $school)->get(['id', 'student_id', 'amount'])
            ->map(fn ($p): array => ['school_id' => $school, 'payment_id' => $p->id, 'student_charge_id' => $first[$p->student_id], 'amount' => $p->amount,
                'created_at' => $now, 'updated_at' => $now])->all();

        foreach (array_chunk($allocations, self::CHUNK) as $chunk) {
            DB::table('payment_allocations')->insert($chunk);
        }

        DB::table('sequences')->insert(['school_id' => $school, 'name' => 'receipt:'.$branch->id, 'value' => $number, 'created_at' => $now, 'updated_at' => $now]);

        return [count($charges), $number];
    }

    /**
     * @param  list<Section>  $sections
     * @param  array<int, list<int>>  $students
     */
    private function attendance(AcademicYear $year, array $sections, array $students, int $days, CarbonImmutable $today): int
    {
        $school = app(CurrentSchool::class)->idOrFail();
        $statuses = app(Statuses::class)->all()->pluck('id', 'key')->all();
        $open = app(SchoolCalendar::class)->openDaysBetween($year->starts_on->toDateString(), $today->subDay()->toDateString());
        $open = array_slice($open, -$days);
        $marks = 0;
        $rows = [];

        foreach ($open as $d => $day) {
            foreach ($sections as $s => $section) {
                $at = $day.' 05:05:00';
                $session = DB::table('attendance_sessions')->insertGetId([
                    'school_id' => $school, 'ulid' => strtolower((string) Str::ulid()), 'academic_year_id' => $year->id, 'section_id' => $section->id,
                    'on_date' => $day, 'slot' => 0, 'version' => 1, 'created_at' => $at, 'updated_at' => $at,
                ]);

                foreach ($students[$section->id] ?? [] as $student) {
                    // About 4% absent and 3% late, spread evenly (no randomness needed for speed).
                    $roll = ($student * 31 + $d * 17 + $s) % 100;
                    $rows[] = ['school_id' => $school, 'attendance_session_id' => $session, 'student_id' => $student,
                        'status_id' => $statuses[$roll < 4 ? 'absent' : ($roll < 7 ? 'late' : 'present')], 'on_date' => $day,
                        'created_at' => $at, 'updated_at' => $at];
                    $marks++;

                    if (count($rows) >= self::CHUNK) {
                        DB::table('attendance_records')->insert($rows);
                        $rows = [];
                    }
                }
            }
        }

        if ($rows !== []) {
            DB::table('attendance_records')->insert($rows);
        }

        return $marks;
    }
}
