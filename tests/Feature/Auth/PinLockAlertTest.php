<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Notifications\Models\UserNotification;
use Tests\TestCase;

/** A locked PIN tells the school's people who watch sign-in safety (D60). */
final class PinLockAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_school_hears_when_a_students_pin_locks(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);
        $principal = $this->withRole($school, DefaultRoles::PRINCIPAL);
        $vice = $this->withRole($school, DefaultRoles::VICE_PRINCIPAL);
        $teacher = $this->withRole($school, DefaultRoles::TEACHER);
        $accountant = $this->withRole($school, DefaultRoles::ACCOUNTANT);
        $student = $this->withRole($school, DefaultRoles::STUDENT, User::factory()->create([
            'name' => 'Yusuf Kamau', 'email' => null, 'username' => 'yusuf.k', 'password' => null, 'pin_hash' => Hash::make('482913'),
        ]));
        // A second school of the same student: its people hear too, each school only its own.
        $other = $this->makeSchool();
        $otherOwner = $this->withRole($other, DefaultRoles::OWNER);
        $this->withRole($other, DefaultRoles::STUDENT, $student);
        // A custom role given the right hears as well.
        $nurse = $this->withRole($school, DefaultRoles::TEACHER);
        $this->inSchool($school, function () use ($nurse): void {
            $role = Role::query()->create(['name' => 'Safety', 'permissions' => ['members.security_alerts'], 'field_access' => []]);
            MembershipRole::query()->create(['membership_id' => Membership::query()->where('user_id', $nurse->id)->value('id'), 'role_id' => $role->id]);
        });

        for ($i = 1; $i <= 4; $i++) {
            $this->fromApp()->postJson('/api/v1/auth/pin-login', ['username' => 'yusuf.k', 'pin' => '000000'])->assertStatus(422);
        }

        $this->assertSame(0, UserNotification::query()->withoutGlobalScopes()->count(), 'Not locked yet.');
        $this->fromApp()->postJson('/api/v1/auth/pin-login', ['username' => 'yusuf.k', 'pin' => '000000'])->assertStatus(422);

        $told = UserNotification::query()->withoutGlobalScopes()->orderBy('user_id')->get();
        $this->assertSame(
            [[$school->id, $owner->id], [$school->id, $principal->id], [$school->id, $vice->id], [$other->id, $otherOwner->id], [$school->id, $nurse->id]],
            $told->map(fn (UserNotification $n): array => [(int) $n->school_id, (int) $n->user_id])->sortBy(fn (array $r): int => $r[1])->values()->all(),
        );
        $this->assertNotContains($teacher->id, $told->pluck('user_id')->all());
        $this->assertNotContains($accountant->id, $told->pluck('user_id')->all());
        $this->assertSame('security.pin_locked', $told->first()?->type);
        $this->assertSame('PIN locked: Yusuf Kamau', $told->first()?->title);
        $this->assertSame('Yusuf Kamau (yusuf.k) typed a wrong PIN 5 times. Sign-in is blocked for 15 minutes. Staff can unlock it in People.',
            $told->first()?->body);

        // Unknown usernames lock too, but there is nobody to tell.
        for ($i = 1; $i <= 5; $i++) {
            $this->fromApp()->postJson('/api/v1/auth/pin-login', ['username' => 'nobody.here', 'pin' => '000000']);
        }

        $this->assertSame(5, UserNotification::query()->withoutGlobalScopes()->count());
    }
}
