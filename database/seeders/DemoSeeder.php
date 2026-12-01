<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Schools\SignupService;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Demo school for local work and the separate live-demo database (D5).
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

    public function run(
        SignupService $signup,
        RoleManager $roles,
        ActivityLog $activity,
        CurrentSchool $context,
        SchoolSettings $settings,
    ): void {
        if (! self::allowed()) {
            throw new RuntimeException('Demo data may only be seeded locally or on the demo database (SCHOOLMS_DEMO_DATABASE=true).');
        }

        if (School::query()->withTrashed()->where('code', self::CODE)->exists()) {
            $this->command?->info('The demo school exists already. Nothing to do.');

            return;
        }

        DB::transaction(function () use ($signup, $roles, $activity, $context, $settings): void {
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

            $activity->as($owner, fn () => $context->runAs($school, function () use ($roles, $settings, $owner): void {
                $settings->update(['school.levels' => ['primary', 'secondary'], 'security.staff_idle_minutes' => 60]);
                $north = Branch::query()->create(['name' => 'North campus', 'code' => 'NORTH']);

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
                }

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

            // Local machines also get a Super Admin to try /admin. Never on the demo database.
            if (app()->environment('local')) {
                $this->person('Platform Owner', 'platform')->forceFill([
                    'platform_role' => 'owner',
                    'two_factor_secret' => self::LOCAL_TWO_FACTOR_SECRET,
                    'two_factor_confirmed_at' => now(),
                ])->save();
            }
        });

        $this->command?->info('Demo school ready. Sign in as demo.owner@schoolms.test (or a username such as "demo.teacher1") with password "'.self::PASSWORD.'".');
    }

    public static function allowed(): bool
    {
        return app()->environment(['local', 'testing']) || config('schoolms.demo_database') === true;
    }

    private function person(string $name, string $username): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => "demo.$username@schoolms.test",
            'username' => "demo.$username",
            'password' => self::PASSWORD,
            'locale' => 'en',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
