<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\PlatformAuditEntry;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class PlatformStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = $this->staff('owner', 'Kulmiss');
        $this->actingAs($this->owner)->fromApp();
    }

    private function staff(string $role, string $name = 'Helper'): User
    {
        return User::factory()->create(['name' => $name, 'platform_role' => $role, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    public function test_a_new_helper_gets_an_account_and_a_set_password_email(): void
    {
        $this->postJson('/api/v1/platform/staff', ['name' => 'Sara Support', 'email' => ' Sara@SchoolMS.test ', 'role' => 'support'])
            ->assertCreated()->assertJsonPath('new_account', true);

        $sara = User::query()->where('email', 'sara@schoolms.test')->sole();
        $this->assertSame('support', $sara->platform_role);
        Notification::assertSentTo($sara, ResetPassword::class);

        $log = PlatformAuditEntry::query()->where('action', 'staff.added')->sole();
        $this->assertSame($this->owner->id, $log->actor_user_id);
        $this->assertSame('support', $log->changes['role']['new']);

        $this->getJson('/api/v1/platform/staff')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role', 'owner')
            ->assertJsonPath('data.1.email', 'sara@schoolms.test')
            ->assertJsonPath('data.1.two_factor', false);
    }

    public function test_an_existing_account_becomes_a_helper_without_an_email(): void
    {
        $person = User::factory()->create(['email' => 'ben@example.test']);

        $this->postJson('/api/v1/platform/staff', ['name' => 'Ignored', 'email' => 'ben@example.test', 'role' => 'billing'])
            ->assertCreated()->assertJsonPath('new_account', false)->assertJsonPath('id', $person->ulid);

        $this->assertSame('billing', $person->refresh()->platform_role);
        $this->assertNotSame('Ignored', $person->name);
        Notification::assertNothingSent();

        $this->postJson('/api/v1/platform/staff', ['name' => 'Ben', 'email' => 'ben@example.test', 'role' => 'support'])->assertStatus(409);
    }

    public function test_roles_can_change_and_helpers_can_be_removed(): void
    {
        $helper = $this->staff('support');

        $this->patchJson("/api/v1/platform/staff/{$helper->ulid}", ['role' => 'billing'])->assertOk();
        $this->assertSame('billing', $helper->refresh()->platform_role);
        $this->patchJson("/api/v1/platform/staff/{$helper->ulid}", ['role' => 'owner'])->assertUnprocessable();

        $this->deleteJson("/api/v1/platform/staff/{$helper->ulid}")->assertOk();
        $this->assertNull($helper->refresh()->platform_role);
        $this->assertNotNull(User::query()->find($helper->id), 'The account stays.');

        // A removed helper loses Super Admin at once.
        $this->switchTo($helper)->fromApp()->getJson('/api/v1/platform/overview')->assertNotFound();

        $this->assertSame(['staff.role_changed', 'staff.removed'], PlatformAuditEntry::query()->orderBy('seq')->pluck('action')->all());
    }

    public function test_the_owner_and_non_staff_cannot_be_changed_here(): void
    {
        $other = $this->staff('owner', 'Second owner');
        $plain = User::factory()->create();

        $this->patchJson("/api/v1/platform/staff/{$this->owner->ulid}", ['role' => 'support'])->assertNotFound();
        $this->deleteJson("/api/v1/platform/staff/{$other->ulid}")->assertNotFound();
        $this->deleteJson("/api/v1/platform/staff/{$plain->ulid}")->assertNotFound();
        $this->postJson('/api/v1/platform/staff', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'owner'])->assertUnprocessable();
        $this->assertSame('owner', $this->owner->refresh()->platform_role);
    }

    public function test_only_the_owner_manages_helpers(): void
    {
        foreach (['support', 'billing'] as $role) {
            $helper = $this->staff($role);
            $this->switchTo($helper)->fromApp();
            $this->getJson('/api/v1/platform/staff')->assertForbidden();
            $this->postJson('/api/v1/platform/staff', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'support'])->assertForbidden();
            $this->deleteJson("/api/v1/platform/staff/{$helper->ulid}")->assertForbidden();
        }

        $this->switchTo(User::factory()->create())->fromApp()->getJson('/api/v1/platform/staff')->assertNotFound();
    }

    public function test_a_helper_without_two_step_sign_in_cannot_use_super_admin(): void
    {
        $this->postJson('/api/v1/platform/staff', ['name' => 'Sara', 'email' => 'sara@schoolms.test', 'role' => 'support'])->assertCreated();
        $sara = User::query()->where('email', 'sara@schoolms.test')->sole();

        $this->switchTo($sara)->fromApp()->getJson('/api/v1/platform/overview')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
    }
}
