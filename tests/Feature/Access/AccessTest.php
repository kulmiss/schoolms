<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Access\FieldAccess;
use App\Models\Branch;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AccessTest extends TestCase
{
    use RefreshDatabase;

    private function access(): Access
    {
        return app(Access::class);
    }

    public function test_every_new_school_gets_the_8_prebuilt_roles_of_its_own(): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];

        $keysA = $this->inSchool($a, fn () => Role::query()->orderBy('key')->pluck('key')->all());
        $keysB = $this->inSchool($b, fn () => Role::query()->pluck('id')->all());

        $this->assertSame(['accountant', 'owner', 'parent', 'principal', 'registrar', 'student', 'teacher', 'vice_principal'], $keysA);
        $this->assertCount(8, $keysB);
        $this->assertEmpty(array_intersect($keysB, $this->inSchool($a, fn () => Role::query()->pluck('id')->all())));
    }

    public function test_the_owner_can_do_everything_but_only_in_their_school(): void
    {
        [$mine, $other] = [$this->makeSchool(), $this->makeSchool()];
        $owner = $this->withRole($mine, DefaultRoles::OWNER);

        $this->inSchool($mine, fn () => $this->assertTrue($this->access()->can($owner, 'roles.manage')));
        $this->inSchool($mine, fn () => $this->assertSame(FieldAccess::Edit, $this->access()->field($owner, 'member.contact')));
        $this->inSchool($other, fn () => $this->assertFalse($this->access()->can($owner, 'roles.manage')));
    }

    public function test_unknown_permissions_are_always_refused(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);

        $this->inSchool($school, fn () => $this->assertFalse($this->access()->can($owner, 'made.up')));
    }

    public function test_prebuilt_roles_get_their_default_rights(): void
    {
        $school = $this->makeSchool();
        $principal = $this->withRole($school, DefaultRoles::PRINCIPAL);
        $teacher = $this->withRole($school, DefaultRoles::TEACHER);
        $parent = $this->withRole($school, DefaultRoles::PARENT);

        $this->inSchool($school, function () use ($principal, $teacher, $parent): void {
            $this->assertTrue($this->access()->can($principal, 'members.manage'));
            $this->assertFalse($this->access()->can($principal, 'roles.manage'));
            $this->assertFalse($this->access()->can($teacher, 'members.view'));
            // Parents get nothing from the core; only what modules give them (the calendar, the parent portal).
            $this->assertSame(['calendar.view', 'portal.view'], $this->access()->permissions($parent));
            $this->assertTrue($this->access()->isStaff($teacher));
            $this->assertFalse($this->access()->isStaff($parent));
        });
    }

    public function test_a_role_for_one_branch_works_only_in_that_branch(): void
    {
        $school = $this->makeSchool();
        [$north, $south] = $this->inSchool($school, fn () => [Branch::factory()->create(), Branch::factory()->create()]);
        $registrar = $this->withRole($school, DefaultRoles::REGISTRAR, null, $north->id);

        $this->inSchool($school, function () use ($registrar, $north, $south): void {
            $this->assertFalse($this->access()->can($registrar, 'members.view'), 'Not for the whole school.');
            $this->assertTrue($this->access()->can($registrar, 'members.view', $north->id));
            $this->assertFalse($this->access()->can($registrar, 'members.view', $south->id));
            $this->assertSame([$north->id], $this->access()->branchesFor($registrar, 'members.view'));
            $this->assertSame([], $this->access()->branchesFor($registrar, 'roles.manage'));
        });
    }

    public function test_school_wide_roles_cover_every_branch(): void
    {
        $school = $this->makeSchool();
        $branch = $this->inSchool($school, fn () => Branch::factory()->create());
        $principal = $this->withRole($school, DefaultRoles::PRINCIPAL);

        $this->inSchool($school, function () use ($principal, $branch): void {
            $this->assertTrue($this->access()->can($principal, 'members.view', $branch->id));
            $this->assertNull($this->access()->branchesFor($principal, 'members.view'));
        });
    }

    public function test_field_access_is_the_strongest_of_all_roles(): void
    {
        $school = $this->makeSchool();
        $user = $this->withRole($school, DefaultRoles::TEACHER);

        $this->inSchool($school, fn () => $this->assertSame(FieldAccess::Hidden, $this->access()->field($user, 'member.contact')));

        $this->inSchool($school, function () use ($user): void {
            $custom = Role::factory()->create(['field_access' => ['member.contact' => 'edit']]);
            MembershipRole::query()->create([
                'membership_id' => $this->access()->membership($user)?->id,
                'role_id' => $custom->id,
            ]);
        });
        $this->access()->flush();

        $this->inSchool($school, fn () => $this->assertSame(FieldAccess::Edit, $this->access()->field($user, 'member.contact')));
    }

    public function test_suspended_members_have_no_rights(): void
    {
        $school = $this->makeSchool();
        $principal = $this->withRole($school, DefaultRoles::PRINCIPAL);
        $this->inSchool($school, fn () => $this->access()->membership($principal)?->forceFill(['status' => 'suspended'])->save());
        $this->access()->flush();

        $this->inSchool($school, fn () => $this->assertFalse($this->access()->can($principal, 'members.view')));
    }

    public function test_people_outside_the_school_have_no_rights(): void
    {
        $school = $this->makeSchool();
        $stranger = User::factory()->create();

        $this->inSchool($school, fn () => $this->assertSame([], $this->access()->permissions($stranger)));
    }
}
