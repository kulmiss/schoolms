<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Access\Access;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Calendar\SchoolCalendar;
use Modules\Diary\DiaryBook;
use Modules\Leave\LeaveBook;
use Modules\LessonPlans\PlanBook;
use Modules\Payroll\Models\PayItem;
use Modules\Payroll\Models\StaffPay;
use Modules\Payroll\Models\StaffPayItem;
use Modules\Payroll\PayrollDesk;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Timetable\Models\TimetableEntry;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Phase 7 demo data for the school with the demo parent: leave, payroll (last month approved, this month a
 * draft), lesson plans with approval on, and a class diary the demo child's class shares — made through the
 * same services the screens use.
 */
final class DemoStaffTools
{
    public function __construct(
        private readonly LeaveBook $leave,
        private readonly PayrollDesk $payroll,
        private readonly PlanBook $plans,
        private readonly DiaryBook $diary,
        private readonly SchoolCalendar $calendar,
        private readonly SchoolSettings $settings,
        private readonly Access $access,
    ) {}

    /**
     * @return array{leave: int, payslips: int, plans: int, diary: int}
     */
    public function fill(School $school, User $owner, Student $child, int $seed): array
    {
        $random = new Randomizer(new Mt19937($seed + 7));
        $principal = $this->user('demo.principal');
        $teacher = $this->user('demo.teacher1');
        $today = CarbonImmutable::now($school->timezone);

        // Leave: the ready types, one approved, one waiting, one approved unpaid day last month.
        $types = $this->leave->types()->keyBy('name');
        $type = fn (string $name): string => ($types->get($name) ?? throw new RuntimeException("Missing leave type [$name]."))->ulid;
        $lastMonth = $today->subMonthNoOverflow()->startOfMonth();
        $leave = 0;
        // Leave belongs to a school year: between two years (e.g. August) there are no such days.
        $inYear = fn (array $days): array => array_values(array_filter($days, fn (string $day): bool => AcademicYear::query()
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->exists()));
        $open = $inYear($this->calendar->openDaysBetween($lastMonth->toDateString(), $lastMonth->endOfMonth()->toDateString()));
        $approved = [
            [$teacher, 'Annual leave', $open[0] ?? null, $open[1] ?? null, 'Family wedding'],
            // The last working day of last month, so it is there whatever the month looks like.
            [$this->user('demo.teacher2'), 'Unpaid leave', $open[count($open) - 1] ?? null, $open[count($open) - 1] ?? null, 'Personal matter'],
        ];

        foreach ($approved as [$who, $name, $from, $to, $reason]) {
            if ($from === null || $to === null) {
                continue;
            }

            $request = $this->leave->request($who, ['type' => $type($name), 'starts_on' => $from, 'ends_on' => $to, 'reason' => $reason]);
            $this->leave->decide($principal, $request, true, null);
            $leave++;
        }

        // Up to two months ahead: a long holiday (e.g. the Christmas break) never leaves it empty.
        $soon = $inYear($this->calendar->openDaysBetween($today->addDays(7)->toDateString(), $today->addDays(60)->toDateString()));

        if ($soon !== []) {
            $this->leave->request($teacher, ['type' => $type('Sick leave'), 'starts_on' => $soon[0], 'ends_on' => $soon[0], 'reason' => 'Doctor visit']);
            $leave++;
        }

        // Payroll: transport for everyone, housing for teachers, tax and pension rules; every staff member's pay.
        $items = [
            ['name' => 'Transport', 'kind' => 'allowance', 'method' => 'basic', 'value' => 1000, 'cap' => null, 'for_everyone' => true],
            ['name' => 'Housing', 'kind' => 'allowance', 'method' => 'fixed', 'value' => 500_000, 'cap' => null, 'for_everyone' => false],
            ['name' => 'Income tax', 'kind' => 'deduction', 'method' => 'gross', 'value' => 1000, 'cap' => null, 'for_everyone' => true],
            ['name' => 'Pension', 'kind' => 'deduction', 'method' => 'basic', 'value' => 500, 'cap' => 200_000, 'for_everyone' => true],
        ];
        $made = [];

        foreach ($items as $i => $item) {
            $made[$item['name']] = PayItem::query()->create($item + ['position' => $i + 1]);
        }

        $staff = Membership::query()->with('user')->where('status', Membership::STATUS_ACTIVE)->get()
            ->filter(fn (Membership $m): bool => $m->user !== null && $m->user_id !== $owner->id && $this->access->isStaff($m->user));

        foreach ($staff as $membership) {
            $username = (string) $membership->user?->username;
            $basic = match (true) {
                $username === 'demo.principal' => 12_000_000,
                $username === 'demo.accountant', $username === 'demo.registrar' => 6_500_000,
                default => $random->getInt(40, 60) * 100_000,
            };
            $pay = StaffPay::query()->create(['membership_id' => $membership->id, 'basic' => $basic, 'on_payroll' => true]);

            if (! in_array($username, ['demo.principal', 'demo.accountant', 'demo.registrar'], true)) {
                StaffPayItem::query()->create(['staff_pay_id' => $pay->id, 'pay_item_id' => $made['Housing']->id]);
            }
        }

        [$year, $month] = $this->payroll->thisMonth($school);
        [$prevYear, $prevMonth] = $month === 1 ? [$year - 1, 12] : [$year, $month - 1];
        $previous = $this->payroll->open($school, $prevYear, $prevMonth);
        $this->payroll->approve($owner, $previous);
        $this->payroll->open($school, $year, $month);
        $payslips = $staff->count() * 2;

        // Lesson plans, with approval on: one approved, one waiting, one sent back.
        $this->settings->update(['lessonplans.approval' => true, 'diary.visible_classes' => []]);
        $option = $this->plans->options($teacher)->first() ?? throw new RuntimeException('The demo teacher has no class.');
        $planSubject = $option['subjects']->first() ?? throw new RuntimeException('The demo teacher has no subject.');
        $plans = 0;

        foreach ([[-7, 'Fractions: halves and quarters', true, null], [0, 'Adding fractions', null, null], [7, 'Decimals', false, 'Please add a group task.']] as [$days, $topic, $approve, $note]) {
            $plan = $this->plans->save($teacher, null, ['section' => $option['section']->ulid, 'subject' => $planSubject->ulid,
                'week_of' => $today->addDays($days)->toDateString(), 'topic' => $topic, 'objectives' => 'Pupils can work with '.mb_strtolower($topic).'.',
                'activities' => 'Group work with paper strips, then practice in pairs.', 'resources' => 'Paper strips, textbook', 'assessment' => 'Five short questions']);
            $this->plans->submit($plan);

            if ($approve !== null) {
                $this->plans->review($principal, $plan, $approve, $note);
            }

            $plans++;
        }

        // The demo child's class shares its diary; its teachers wrote after each lesson of the last five school days
        // (looking back far enough to pass a holiday, e.g. the end-of-year break).
        $year = Enrollments::currentYear() ?? throw new RuntimeException('No current year.');
        $section = Section::query()->with('schoolClass')->findOrFail((int) Enrollment::query()->where('student_id', $child->id)
            ->where('academic_year_id', $year->id)->whereNull('ends_on')->value('section_id'));
        $this->diary->setVisibleClasses([(string) $section->schoolClass?->ulid]);
        $days = array_slice($this->calendar->openDaysBetween($today->subDays(60)->toDateString(), $today->subDay()->toDateString()), -5);
        $topics = ['Reading: chapter 3', 'Fractions practice', 'Plants and their parts', 'Map of Kenya', 'Songs and rhythm', 'Ball skills', 'New words'];
        $entries = 0;

        foreach ($days as $day) {
            $weekday = CarbonImmutable::parse($day)->dayOfWeek;

            foreach (TimetableEntry::query()->with('teacher.user')->where('academic_year_id', $year->id)->where('section_id', $section->id)
                ->where('weekday', $weekday)->whereNotNull('teacher_id')->orderBy('period_id')->get() as $lesson) {
                $writer = $lesson->teacher?->user;

                if ($writer instanceof User) {
                    $this->diary->write($writer, ['lesson' => $lesson->ulid, 'section' => null, 'subject' => null, 'on_date' => $day,
                        'taught' => $topics[$random->getInt(0, count($topics) - 1)].'.']);
                    $entries++;
                }
            }
        }

        return ['leave' => $leave, 'payslips' => $payslips, 'plans' => $plans, 'diary' => $entries];
    }

    private function user(string $username): User
    {
        return User::query()->where('username', $username)->first() ?? throw new RuntimeException("Missing demo person [$username].");
    }
}
