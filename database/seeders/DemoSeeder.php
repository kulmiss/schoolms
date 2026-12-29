<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Models\Branch;
use App\Models\FeedbackReport;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\WhatsNewPost;
use App\Schools\SignupService;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Closure;
use Database\Seeders\Demo\DemoProfile;
use Database\Seeders\Demo\DemoSchoolBuilder;
use Database\Seeders\Demo\DemoYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Demo schools for local work and the separate live-demo database (D5):
 * "Sunrise Demo School" (KG to secondary, 2 branches), "Hope Primary School" (Ethiopian calendar)
 * and "Bright Future Skills Centre" (tuition, language, computer and skills courses), about 1,500 students.
 * Refuses to run anywhere else, so demo data is never mixed with real schools.
 *
 * Every demo account uses the password below. It is NOT a secret: demo only.
 */
final class DemoSeeder extends Seeder
{
    public const CODE = 'DEMO';

    public const PASSWORD = 'demo-password';

    /** Same well-known test key as the docs of every TOTP app; local only. */
    public const LOCAL_TWO_FACTOR_SECRET = 'JBSWY3DPEHPK3PXP';

    public const SCHOOLS = ['DEMO', 'HOPE', 'SKILL'];

    public function run(
        SignupService $signup,
        RoleManager $roles,
        ActivityLog $activity,
        CurrentSchool $context,
        SchoolSettings $settings,
        DemoSchoolBuilder $builder,
    ): void {
        if (! self::allowed()) {
            throw new RuntimeException('Demo data may only be seeded locally or on the demo database (SCHOOLMS_DEMO_DATABASE=true).');
        }

        if (School::query()->withTrashed()->whereIn('code', self::SCHOOLS)->exists()) {
            $this->command?->info('The demo school exists already. Nothing to do.');

            return;
        }

        DB::transaction(function () use ($signup, $roles, $activity, $context, $settings, $builder): void {
            $owner = $this->person('Sara Bekele', 'owner');
            $school = $signup->register($owner, [
                'school_name' => 'Sunrise Demo School',
                'country' => 'KE',
                'currency' => 'KES',
                'timezone' => 'Africa/Nairobi',
                'calendar' => 'gregorian',
            ]);

            // A fixed code, so the seeder can tell the demo school apart; Pro plan to show everything.
            $school->forceFill([
                'code' => self::CODE,
                'is_demo' => true,
                'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
                'setup_completed_at' => now(),
            ])->saveQuietly();

            // Everything below is done by the owner, as in real life.
            Auth::setUser($owner);

            $activity->as($owner, fn () => $context->runAs($school, function () use ($roles, $settings, $owner, $builder): void {
                $settings->update(['security.staff_idle_minutes' => 60]);
                $north = Branch::query()->create(['name' => 'North campus', 'code' => 'NORTH']);
                $people = [];

                $staff = [
                    ['Daniel Mwangi', 'principal', DefaultRoles::PRINCIPAL, null],
                    ['Halima Noor', 'teacher1', DefaultRoles::TEACHER, null],
                    ['Peter Otieno', 'teacher2', DefaultRoles::TEACHER, $north],
                    ['Grace Wanjiru', 'accountant', DefaultRoles::ACCOUNTANT, null],
                    ['Ahmed Yusuf', 'registrar', DefaultRoles::REGISTRAR, null],
                    ['Mary Achieng', 'parent', DefaultRoles::PARENT, null],
                ];

                foreach ($staff as [$name, $username, $roleKey, $branch]) {
                    $user = $this->person($name, $username);
                    $membership = Membership::query()->create(['user_id' => $user->id, 'status' => Membership::STATUS_ACTIVE]);
                    $role = $roles->roleByKey($roleKey) ?? throw new RuntimeException("Missing role [$roleKey].");
                    $roles->setRoles($membership, [['role' => $role, 'branch' => $branch]], $owner);
                    $people[$username] = $membership;
                }

                $person = fn (string $username): Membership => $people[$username] ?? throw new RuntimeException("Missing demo person [$username].");

                // The demo's school years follow today's date (the live demo is rebuilt for years).
                $year = DemoYear::forToday();
                $builder->build($owner, new DemoProfile(
                    region: 'kenya',
                    phone: '+2547',
                    seed: 2026,
                    levels: ['kg', 'primary', 'secondary'],
                    sections: ['kg' => ['A'], 'primary' => ['A', 'B'], 'secondary' => ['A', 'B']],
                    perSection: ['kg' => 22, 'primary' => 30, 'secondary' => 33],
                    branchOf: ['secondary:B' => $north],
                    teacherPrefix: 'demo',
                    presetTeachers: [
                        ['membership' => $person('teacher1'), 'group' => 'primary:MATH', 'branch' => null],
                        ['membership' => $person('teacher2'), 'group' => 'secondary:MATH', 'branch' => $north],
                    ],
                    alumni: 30,
                    left: 8,
                    previous: $year->year(['2025/2026', '2025-09-01', '2026-07-31']),
                    current: $year->year(['2026/2027', '2026-09-01', '2027-07-31']),
                    holidays: $year->holidays([
                        ['Mashujaa Day', '2025-10-20', '2025-10-20'], ['Christmas break', '2025-12-15', '2026-01-02'],
                        ['Easter break', '2026-04-02', '2026-04-10', 'easter'], ['Labour Day', '2026-05-01', '2026-05-01'],
                        ['Madaraka Day', '2026-06-01', '2026-06-01'], ['Mashujaa Day', '2026-10-20', '2026-10-20'],
                        ['Mid-term break', '2026-10-26', '2026-10-30'], ['Jamhuri Day', '2026-12-12', '2026-12-12'],
                        ['Christmas break', '2026-12-14', '2027-01-01'],
                    ]),
                    parentUser: $person('parent')->user()->firstOrFail(),
                    otherStaff: [
                        [$person('principal'), 'Principal', 'Leadership'],
                        [$person('accountant'), 'Accountant', 'Finance'],
                        [$person('registrar'), 'Registrar', 'Office'],
                    ],
                ));

                Role::query()->create([
                    'name' => 'Librarian', 'description' => 'Looks after the library.', 'is_system' => false,
                    'permissions' => ['members.view'], 'field_access' => [],
                ]);

                // Something in the recycle bin to try "Restore" on.
                Role::query()->create([
                    'name' => 'Old exam team', 'is_system' => false, 'permissions' => [], 'field_access' => [],
                ])->delete();
            }));

            Auth::forgetUser();

            $this->hopePrimary($signup, $roles, $activity, $context, $builder);
            $this->skillsCentre($signup, $roles, $activity, $context, $builder);

            // Phase 8: "What's new" posts and one feedback report to look at.
            WhatsNewPost::query()->create(['title' => 'Dashboards and reports', 'audience' => 'everyone', 'published_at' => now()->subDays(3),
                'body' => "Every role now has its own dashboard with charts.\nReady-made reports download as CSV, Excel or PDF."]);
            WhatsNewPost::query()->create(['title' => 'Plan & billing page', 'audience' => 'owners', 'published_at' => now()->subDay(),
                'body' => 'Owners can see their plan, what they use and our invoices under Settings → Plan & billing.']);
            $context->runAs($school, fn () => FeedbackReport::query()->create([
                'user_id' => $owner->id, 'kind' => 'idea', 'status' => 'new', 'page' => '/attendance',
                'message' => 'It would be nice to print the class list with photos.',
            ]));

            // Local machines also get a Super Admin to try /admin. Never on the demo database.
            if (app()->environment('local')) {
                $this->person('Platform Owner', 'platform')->forceFill([
                    'platform_role' => 'owner',
                    'two_factor_secret' => self::LOCAL_TWO_FACTOR_SECRET,
                    'two_factor_confirmed_at' => now(),
                ])->save();
            }
        });

        $this->command?->info('Demo schools ready. Sign in as demo.owner (Sunrise), demo.hope.owner (Hope Primary) or demo.skills.owner (Skills Centre), or a username such as "demo.teacher1", with password "'.self::PASSWORD.'".');
    }

    /** Primary only, Ethiopian calendar, two semesters. */
    private function hopePrimary(SignupService $signup, RoleManager $roles, ActivityLog $activity, CurrentSchool $context, DemoSchoolBuilder $builder): void
    {
        $owner = $this->person('Hana Tesfaye', 'hope.owner');
        $school = $this->school($signup, $owner, 'HOPE', 'pro', [
            'school_name' => 'Hope Primary School', 'country' => 'ET', 'currency' => 'ETB',
            'timezone' => 'Africa/Addis_Ababa', 'calendar' => 'ethiopian',
        ]);

        $this->inSchool($activity, $context, $owner, $school, function () use ($roles, $owner, $builder): void {
            $principal = $this->staff($roles, $owner, 'Dawit Alemu', 'hope.principal', DefaultRoles::PRINCIPAL);
            $accountant = $this->staff($roles, $owner, 'Meron Girma', 'hope.accountant', DefaultRoles::ACCOUNTANT);

            $year = DemoYear::forToday();
            $builder->build($owner, new DemoProfile(
                region: 'ethiopia',
                phone: '+2519',
                seed: 2019,
                levels: ['primary'],
                sections: ['primary' => ['A', 'B']],
                perSection: ['primary' => 37],
                previous: $year->year(['2018 E.C.', '2025-09-11', '2026-07-07']),
                current: $year->year(['2019 E.C.', '2026-09-11', '2027-07-07']),
                terms: 2,
                termWord: 'Semester',
                periods: 7,
                teacherPrefix: 'demo.hope',
                alumni: 20,
                left: 6,
                holidays: $year->holidays([
                    ['Genna (Christmas)', '2026-01-07', '2026-01-07'], ['Timket', '2026-01-19', '2026-01-19'],
                    ['Adwa Victory Day', '2026-03-02', '2026-03-02'], ['Easter break', '2026-04-10', '2026-04-13', 'orthodox-easter'],
                    ['Mid-semester break', '2026-11-16', '2026-11-20'], ['Genna (Christmas)', '2027-01-07', '2027-01-07'],
                ]),
                otherStaff: [[$principal, 'Principal', 'Leadership'], [$accountant, 'Accountant', 'Finance']],
            ));
        });
    }

    /** Afternoon courses, Saturday to Thursday (Friday off), four quarters. */
    private function skillsCentre(SignupService $signup, RoleManager $roles, ActivityLog $activity, CurrentSchool $context, DemoSchoolBuilder $builder): void
    {
        $owner = $this->person('Hodan Warsame', 'skills.owner');
        $school = $this->school($signup, $owner, 'SKILL', 'basic', [
            'school_name' => 'Bright Future Skills Centre', 'country' => 'SO', 'currency' => 'USD',
            'timezone' => 'Africa/Mogadishu', 'calendar' => 'gregorian',
        ]);
        $school->forceFill(['week_start' => 6, 'weekend_days' => [5]])->saveQuietly();

        $this->inSchool($activity, $context, $owner, $school, function () use ($roles, $owner, $builder): void {
            $registrar = $this->staff($roles, $owner, 'Ahmed Jama', 'skills.registrar', DefaultRoles::REGISTRAR);

            $year = DemoYear::forToday();
            $builder->build($owner, new DemoProfile(
                region: 'somalia',
                phone: '+25263',
                seed: 252,
                levels: ['tuition', 'language', 'computer', 'skills'],
                sections: ['tuition' => ['A'], 'language' => ['A'], 'computer' => ['A'], 'skills' => ['A']],
                perSection: ['tuition' => 20, 'language' => 19, 'computer' => 19, 'skills' => 19],
                previous: $year->year(['2025/2026', '2025-09-01', '2026-06-30']),
                current: $year->year(['2026/2027', '2026-09-01', '2027-06-30']),
                terms: 4,
                termWord: 'Quarter',
                weekdays: [6, 0, 1, 2, 3, 4],
                dayStarts: '14:00',
                periods: 4,
                lessonMinutes: 50,
                teacherPrefix: 'demo.skills',
                alumni: 10,
                left: 4,
                holidays: $year->holidays([
                    ['Eid break', '2026-03-19', '2026-03-23', 'eid-fitr'], ['Eid break', '2026-05-26', '2026-05-30', 'eid-adha'],
                    ['Independence Day', '2026-06-26', '2026-06-26'], ['Mid-year break', '2026-12-20', '2027-01-02'],
                ]),
                perLessonThisYear: true,
                otherStaff: [[$registrar, 'Registrar', 'Office']],
            ));
        });
    }

    /**
     * @param  array{school_name: string, country: string, currency: string, timezone: string, calendar: string}  $details
     */
    private function school(SignupService $signup, User $owner, string $code, string $plan, array $details): School
    {
        $school = $signup->register($owner, $details);
        $school->forceFill([
            'code' => $code,
            'is_demo' => true,
            'plan_id' => Plan::query()->where('key', $plan)->value('id'),
            'setup_completed_at' => now(),
        ])->saveQuietly();

        return $school;
    }

    /**
     * @param  Closure(): void  $work
     */
    private function inSchool(ActivityLog $activity, CurrentSchool $context, User $owner, School $school, Closure $work): void
    {
        Auth::setUser($owner);
        $activity->as($owner, fn () => $context->runAs($school, $work));
        Auth::forgetUser();
    }

    private function staff(RoleManager $roles, User $owner, string $name, string $username, string $roleKey): Membership
    {
        $user = $this->person($name, $username);
        $membership = Membership::query()->create(['user_id' => $user->id, 'status' => Membership::STATUS_ACTIVE]);
        $role = $roles->roleByKey($roleKey) ?? throw new RuntimeException("Missing role [$roleKey].");
        $roles->setRoles($membership, [['role' => $role, 'branch' => null]], $owner);

        return $membership;
    }

    public static function allowed(): bool
    {
        return app()->environment(['local', 'testing']) || config('schoolms.demo_database') === true;
    }

    private function person(string $name, string $username): User
    {
        return DemoSchoolBuilder::person($name, "demo.$username", self::PASSWORD);
    }
}
