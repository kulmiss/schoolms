<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Activity\ChainVerifier;
use App\Files\PrivateFiles;
use App\Models\Branch;
use App\Models\FeedbackReport;
use App\Models\Membership;
use App\Models\PlatformAuditEntry;
use App\Models\PlatformInvoice;
use App\Models\Role;
use App\Models\School;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WhatsNewPost;
use App\Platform\SchoolDataPurge;
use App\Settings\SchoolSettings as SettingsStore;
use Database\Seeders\Demo\DemoCommunication;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Calendar\SchoolCalendar;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Diary\Models\DiaryEntry;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\ExamClass;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\Mark;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\Results;
use Modules\Fees\Models\CashierClosing;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\CreditEntry;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\Refund;
use Modules\Fees\Models\SiblingRule;
use Modules\Fees\Models\StudentCharge;
use Modules\Finance\Models\FinanceEntry;
use Modules\Homework\Models\Homework;
use Modules\Leave\Models\LeaveRequest;
use Modules\LessonPlans\Models\LessonPlan;
use Modules\Messages\Models\ConversationMessage;
use Modules\Notices\Models\Notice;
use Modules\Payroll\Models\PayrollRun;
use Modules\Payroll\Models\Payslip;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizItem;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Family;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentMedical;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Models\SurveyRecipient;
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

                // A year of attendance: last year and this year up to yesterday, never on closed days.
                $calendar = app(SchoolCalendar::class);
                $this->assertGreaterThan($active * 150, AttendanceRecord::query()->count(), "$school->code attendance");
                $this->assertTrue(AttendanceRecord::query()->where('on_date', '<', '2026-08-01')->exists(), 'last year');
                $this->assertFalse(AttendanceRecord::query()->where('on_date', '>=', $calendar->today())->exists(), 'today is left to try');
                foreach (AttendanceRecord::query()->distinct()->pluck('on_date') as $day) {
                    $this->assertTrue($calendar->isOpen($day->toDateString()), "$school->code has marks on closed day {$day->toDateString()}");
                }
                $this->assertGreaterThan(0, StaffAttendance::query()->count());
                $this->assertGreaterThan(0, AttendanceAlert::query()->whereNull('sent_at')->count());

                // Exams in every term of both years; for each class a term's exams add up to 100%.
                // Last year's results are published; this year's past exams are closed or still open for marks.
                $this->assertGreaterThan(0, Exam::query()->where('status', 'published')->count(), "$school->code published exams");
                $this->assertSame(0, Exam::query()->where('status', 'published')->whereNull('published_at')->count());
                $this->assertSame(0, ExamSubject::query()->whereNull('sits_on')->whereIn('exam_id', Exam::query()->where('status', '!=', 'draft')->select('id'))->count(), "$school->code exam timetable");
                foreach (ExamSubject::query()->whereNotNull('sits_on')->distinct()->pluck('sits_on') as $day) {
                    $this->assertTrue($calendar->isOpen($day->toDateString()), "$school->code has an exam on closed day {$day->toDateString()}");
                }
                foreach (Term::query()->get() as $term) {
                    foreach (app(ExamPlanner::class)->weights($term) as $w) {
                        $this->assertSame(10000, $w['weight_bp'], "$school->code {$w['class']->name} {$term->name}");
                    }
                }

                // Marks for every past exam; results can be worked out and ranked.
                $this->assertGreaterThan($active * 20, Mark::query()->count(), "$school->code marks");
                $this->assertSame(0, Mark::query()->whereNotIn('exam_subject_id', ExamSubject::query()->whereIn('exam_id', Exam::query()->where('status', '!=', 'draft')->select('id'))->select('id'))->count(), 'no marks in draft exams');
                $closed = Exam::query()->where('status', 'published')->where('name', 'End of term')->firstOrFail();
                $section = Section::query()->with('schoolClass')
                    ->whereIn('class_id', ExamClass::query()->where('exam_id', $closed->id)->select('class_id'))->firstOrFail();
                $this->assertGreaterThan(0, app(Results::class)->exam($closed->load('term'), $section)['ranked'], "$school->code results");

                // Last year's report cards: every term and the year, published, with frozen content.
                $lastYear = $years[0]->id;
                $this->assertSame(0, Enrollment::query()->where('academic_year_id', $lastYear)
                    ->whereNotIn('student_id', ReportCard::query()->where('period', ReportCard::YEAR)->where('status', 'published')->select('student_id'))
                    ->count(), "$school->code: a student of last year without a year report card");
                $this->assertSame(0, ReportCard::query()->where('status', '!=', 'published')->count());
                $this->assertSame(0, ReportCard::query()->whereNull('snapshot')->count());
                $this->assertSame(0, ReportCard::query()->whereNull('teacher_comment')->count(), "$school->code comments");

                // A few certificates and letters were given; the leaving letters went to students who left.
                $this->assertSame(['CERT' => 4, 'LET' => 4], CertificateIssue::query()->get()
                    ->countBy(fn (CertificateIssue $i): string => explode('-', $i->number)[0])->sortKeys()->all(), "$school->code papers");
                $this->assertSame(0, CertificateIssue::query()->where('title', 'Leaving letter')
                    ->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))->count());

                // Fees (Phase 5): plans, charges, payments of every kind, discounts, late fees, credit, refunds, closings.
                $this->assertSame(['ACT', 'BUS', 'LATE', 'OPEN', 'TUI'], FeeType::query()->orderBy('code')->pluck('code')->all(), "$school->code fee types");
                $this->assertGreaterThan($active * 3, StudentCharge::query()->count(), "$school->code charges");
                $live = Payment::query()->whereNull('voided_at');
                $this->assertGreaterThan(intdiv($active, 2), (clone $live)->count(), "$school->code payments");
                $this->assertSame(3, Payment::query()->whereNotNull('voided_at')->count());
                $this->assertSame(['bank', 'cash', 'mobile'], (clone $live)->distinct()->orderBy('method')->pluck('method')->all());
                $open = fn () => StudentCharge::query()->whereNull('cancelled_at')->whereRaw('amount > discount + paid');
                $this->assertGreaterThan(0, $open()->where('due_on', '<', now()->toDateString())->count(), "$school->code overdue");
                $this->assertGreaterThan(0, Student::query()->where('status', 'active')->whereNotIn('id', $open()->select('student_id'))->count(), "$school->code paid up");
                $this->assertTrue(SiblingRule::query()->exists());
                $this->assertGreaterThan(0, ChargeDiscount::query()->count(), "$school->code discounts");
                $this->assertGreaterThan(0, StudentCharge::query()->whereNotNull('late_for_charge_id')->count(), "$school->code late fees");
                $this->assertSame(['approved' => 2, 'refused' => 1, 'waiting' => 1], Payment::query()->whereNotNull('advance_status')
                    ->selectRaw('advance_status, count(*) as n')->groupBy('advance_status')->orderBy('advance_status')->pluck('n', 'advance_status')
                    ->map(fn ($n): int => (int) $n)->all(), "$school->code extra money");
                $this->assertSame(['paid', 'waiting'], Refund::query()->orderBy('status')->pluck('status')->all());
                $this->assertGreaterThan(0, CreditEntry::query()->where('kind', 'opening')->count());
                $this->assertGreaterThanOrEqual(10, CashierClosing::query()->count(), "$school->code closings");
                $this->assertSame(0, CashierClosing::query()->where('difference', '!=', 0)->whereNull('reason')->count());
                // Every fee's "paid" = its live receipts + the credit that paid it, never more than it costs.
                $given = PaymentAllocation::query()->whereIn('payment_id', Payment::query()->whereNull('voided_at')->select('id'))
                    ->selectRaw('student_charge_id, sum(amount) as total')->groupBy('student_charge_id')->pluck('total', 'student_charge_id');
                $credit = CreditEntry::query()->whereNotNull('student_charge_id')->selectRaw('student_charge_id, sum(amount) as total')
                    ->groupBy('student_charge_id')->pluck('total', 'student_charge_id');
                foreach (StudentCharge::query()->get(['id', 'amount', 'discount', 'paid']) as $c) {
                    $this->assertSame((int) ($given[$c->id] ?? 0) - (int) ($credit[$c->id] ?? 0), $c->paid, "$school->code charge $c->id");
                    $this->assertLessThanOrEqual($c->amount - $c->discount, $c->paid);
                }

                // A year of expenses and other income, one voided.
                $this->assertGreaterThan(40, FinanceEntry::query()->count(), "$school->code finance");
                $this->assertSame(1, FinanceEntry::query()->whereNotNull('voided_at')->count());
                $this->assertTrue(FinanceEntry::query()->where('kind', 'income')->exists());

                // Staff records are filled in, not empty.
                $this->assertSame(0, StaffProfile::query()->whereNull('job_title')->count(), "$school->code staff without a job title");
            });

            $this->assertTrue(app(ChainVerifier::class)->verify($school)->ok(), "$school->code activity log");
        }

        // The skills centre takes attendance in every lesson this year.
        $this->inSchool($schools[2], fn () => $this->assertSame('period', app(SettingsStore::class)->get('attendance.mode')));

        // The demo parent sees two children; the Sunrise teacher has lessons.
        $sunrise = $schools[0];
        $this->inSchool($sunrise, function (): void {
            $mary = Guardian::query()->whereNotNull('user_id')->sole();
            $this->assertSame(2, StudentGuardian::query()->where('guardian_id', $mary->id)->count());
            $halima = Membership::query()->whereHas('user', fn ($q) => $q->where('username', 'demo.teacher1'))->sole();
            $this->assertGreaterThan(10, TimetableEntry::query()->where('teacher_id', $halima->id)->count());
            $this->assertTrue(Role::query()->where('name', 'Librarian')->exists());
            $this->assertTrue(Role::query()->onlyTrashed()->where('name', 'Old exam team')->exists());

            // Phase 6: the older child signs in; something of each new module is there to try.
            $child = Student::query()->whereHas('user', fn ($q) => $q->where('username', DemoCommunication::STUDENT_USERNAME))->sole();
            $this->assertSame(1, StudentGuardian::query()->where('guardian_id', $mary->id)->where('student_id', $child->id)->count());
            $this->assertSame(2, Notice::query()->count());
            $this->assertSame(3, Homework::query()->count());
            $this->assertSame(1, Quiz::query()->count());
            $this->assertSame(5, QuizItem::query()->count());
            $this->assertSame(['incident' => 1, 'merit' => 1], BehaviourRecord::query()->where('student_id', $child->id)->pluck('kind')->countBy()->sortKeys()->all());
            $this->assertNotNull(BehaviourRecord::query()->where('kind', 'merit')->value('told_at'), 'the parent was told about the merit');
            $this->assertNotNull(Survey::query()->sole()->sent_at);
            // Only the demo parent has a sign-in, so the whole-school survey reaches her alone.
            $this->assertSame([$mary->user_id], SurveyRecipient::query()->pluck('user_id')->all());
            $this->assertSame(2, ConversationMessage::query()->count());

            // Phase 7: leave, payroll (last month approved, this month a draft), lesson plans, a shared class diary.
            $this->assertSame(['approved', 'approved', 'pending'], LeaveRequest::query()->orderBy('id')->pluck('status')->all());
            $this->assertSame(['approved', 'draft'], PayrollRun::query()->orderBy('year')->orderBy('month')->pluck('status')->all());
            $this->assertSame(1, Payslip::query()->where('absence_cut', '>', 0)->whereIn('payroll_run_id', PayrollRun::query()->where('status', 'approved')->select('id'))->count(),
                'the unpaid leave day is cut');
            $this->assertSame(0, Payslip::query()->where('net', '<', 0)->count());
            $this->assertSame(['approved', 'submitted', 'returned'], LessonPlan::query()->orderBy('id')->pluck('status')->all());
            $this->assertGreaterThan(5, DiaryEntry::query()->count());
            $this->assertCount(1, app(SettingsStore::class)->get('diary.visible_classes'));
        });

        // Phase 8: two "What's new" posts and one feedback report.
        $this->assertSame(['everyone', 'owners'], WhatsNewPost::query()->orderBy('id')->pluck('audience')->all());
        $this->assertSame(1, $this->context()->bypass(fn (): int => FeedbackReport::query()->count()));

        // Tests run as "testing", not "local": no Super Admin account is made.
        $this->assertFalse(User::query()->whereNotNull('platform_role')->exists());

        foreach ([DemoCommunication::STUDENT_USERNAME => null, 'demo.teacher1' => 'Halima Noor', 'demo.hope.owner' => 'Hana Tesfaye', 'demo.skills.owner' => 'Hodan Warsame'] as $login => $name) {
            $this->fromApp()->postJson('/api/v1/auth/login', ['login' => $login, 'password' => DemoSeeder::PASSWORD])
                ->assertOk()->assertJsonPath('user.name', $name ?? User::query()->where('username', $login)->value('name'));
            $this->postJson('/api/v1/auth/logout');
        }

        $this->assertPurgeTakesOneSchoolOnly();
    }

    /** Phase 8 (D170): deleting one closed school's data takes all of it, and nothing of the others. */
    private function assertPurgeTakesOneSchoolOnly(): void
    {
        $purge = app(SchoolDataPurge::class);
        // Hope Primary goes; the other two must stay exactly as they are.
        [$gone, $demo, $skill] = [School::query()->where('code', 'HOPE')->sole(), School::query()->where('code', 'DEMO')->sole(), School::query()->where('code', 'SKILL')->sole()];

        // A person in two schools keeps their account; our invoice to the school stays.
        $shared = $this->context()->bypass(fn (): User => Membership::query()->where('school_id', $gone->id)->with('user')->orderBy('id')->firstOrFail()->user ?? throw new LogicException);
        $this->memberOf($skill, $shared);
        $invoice = $this->context()->runAs($gone, fn (): PlatformInvoice => PlatformInvoice::factory()->create());
        // Its logo is a private file: the school row lets go of it, the file goes.
        $file = $this->context()->runAs($gone, fn (): StoredFile => app(PrivateFiles::class)->storeDocument(UploadedFile::fake()->image('logo.png', 20, 20), 'school.logo', null));
        $gone->forceFill(['logo_file_id' => $file->id])->save();
        $otherFile = $this->context()->runAs($demo, fn (): StoredFile => app(PrivateFiles::class)->storeDocument(UploadedFile::fake()->image('note.png', 20, 20), 'test', null));
        $people = $this->context()->bypass(fn () => Membership::query()->where('school_id', $gone->id)->distinct()->pluck('user_id')->all());

        // Closing writes to the school's own log, so close before counting.
        $gone->forceFill(['status' => School::STATUS_CLOSED])->save();
        $before = $this->purgeRowsOf($gone, $purge);
        $beforeDemo = $this->purgeRowsOf($demo, $purge);
        $beforeSkill = $this->purgeRowsOf($skill, $purge);
        $this->assertGreaterThan(5000, array_sum($before), 'The demo school has a lot of data to delete.');

        $done = $purge->run($gone->refresh());

        $this->assertSame(array_sum($before), $done['rows']);
        $this->assertSame([], array_filter($this->purgeRowsOf($gone, $purge)), 'No row of the school is left.');
        $this->assertSame($beforeDemo, $this->purgeRowsOf($demo, $purge));
        $this->assertSame($beforeSkill, $this->purgeRowsOf($skill, $purge));

        $gone->refresh();
        $this->assertNotNull($gone->data_deleted_at);
        $this->assertNull($gone->logo_file_id);
        $this->assertSame(1, PlatformInvoice::query()->withoutGlobalScopes()->whereKey($invoice->id)->count());

        // Accounts: the shared person stays as they were; nobody else keeps personal details.
        $this->assertSame($shared->name, User::query()->find($shared->id)?->name);
        $left = User::query()->whereIn('id', $people)->whereKeyNot($shared->id)->get();
        $this->assertTrue($left->every(fn (User $u): bool => $u->email === null && $u->username === null && $u->name === 'Deleted user'), 'Kept accounts are emptied.');
        $this->assertSame($done['accounts_deleted'] + $done['accounts_cleared'], count($people) - 1);
        $this->assertGreaterThan(0, $done['accounts_deleted']);

        $this->assertGreaterThan(0, $done['files']);
        $this->assertFalse(Storage::disk($file->disk)->exists($file->path));
        $this->assertTrue(Storage::disk($otherFile->disk)->exists($otherFile->path));

        $log = PlatformAuditEntry::query()->where('action', 'school.data_deleted')->sole();
        $this->assertSame($done['rows'], $log->changes['rows']['new']);

        // A second run changes nothing.
        $this->assertSame(['rows' => 0, 'files' => 0, 'accounts_deleted' => 0, 'accounts_cleared' => 0], $purge->run($gone));
    }

    /**
     * @return array<string, int> table => rows of this school
     */
    private function purgeRowsOf(School $school, SchoolDataPurge $purge): array
    {
        $rows = [];

        foreach ($purge->tenantTables() as $table) {
            $rows[$table] = DB::table($table)->where('school_id', $school->id)->count();
        }

        return $rows;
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
