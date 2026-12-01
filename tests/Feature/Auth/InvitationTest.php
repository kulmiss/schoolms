<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Invitations\InvitationAccepted;
use App\Invitations\InvitationService;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class InvitationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $data
     * @return array{invitation: Invitation, token: string, code: string}
     */
    private function invite(School $school, array $data = []): array
    {
        return $this->inSchool($school, fn () => app(InvitationService::class)->create(
            $data + ['name' => 'Halima Noor', 'email' => 'halima@example.com', 'role_key' => 'teacher'],
            null,
        ));
    }

    public function test_only_hashes_are_stored(): void
    {
        $school = $this->makeSchool();
        ['token' => $token, 'code' => $code] = $this->invite($school);

        $this->assertDatabaseMissing('invitations', ['token_hash' => $token]);
        $this->assertSame(10, strlen($code));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $code);
    }

    public function test_the_link_and_the_code_both_show_the_invitation(): void
    {
        $school = $this->makeSchool(['name' => 'Bright Future Academy']);
        ['token' => $token, 'code' => $code] = $this->invite($school);

        $this->getJson("/api/v1/invitations/$token")->assertOk()->assertJsonPath('school', 'Bright Future Academy');
        $this->getJson('/api/v1/invitations/'.strtolower($code))->assertOk()->assertJsonPath('name', 'Halima Noor');
        $this->getJson('/api/v1/invitations/WRONGCODE1')->assertNotFound();
    }

    public function test_a_new_person_creates_an_account_and_joins(): void
    {
        Event::fake([InvitationAccepted::class]);
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school);

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token,
            'name' => 'Halima Noor',
            'username' => 'Halima.N',
            'password' => 'good-password',
            'password_confirmation' => 'good-password',
        ])->assertOk()->assertJsonPath('current_school', $school->ulid);

        $user = User::query()->where('email', 'halima@example.com')->firstOrFail();
        $this->assertSame('halima.n', $user->username);
        $this->assertNotNull($user->email_verified_at, 'The email link proves the email.');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($this->inSchool($school, fn () => Membership::query()->where('user_id', $user->id)->exists()));
        Event::assertDispatched(InvitationAccepted::class, fn (InvitationAccepted $e) => $e->invitation->role_key === 'teacher');
    }

    public function test_joining_with_a_code_does_not_verify_the_email(): void
    {
        $school = $this->makeSchool();
        ['code' => $code] = $this->invite($school);

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $code, 'name' => 'Halima', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertOk();

        $this->assertNull(User::query()->where('email', 'halima@example.com')->value('email_verified_at'));
    }

    public function test_an_invitation_works_only_once(): void
    {
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school, ['email' => null]);
        $body = ['invitation' => $token, 'name' => 'A', 'username' => 'once.only', 'password' => 'good-password', 'password_confirmation' => 'good-password'];

        $this->fromApp()->postJson('/api/v1/invitations/accept', $body)->assertOk();
        $this->fromApp()->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->fromApp()->postJson('/api/v1/invitations/accept', $body)->assertNotFound();
    }

    public function test_expired_invitations_do_not_work(): void
    {
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school);

        $this->travel(Invitation::VALID_DAYS + 1)->days();

        $this->getJson("/api/v1/invitations/$token")->assertNotFound();
    }

    public function test_someone_with_an_account_must_sign_in_first(): void
    {
        User::factory()->create(['email' => 'halima@example.com']);
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school);

        $this->getJson("/api/v1/invitations/$token")->assertJsonPath('existing_account', true);
        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'X', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertStatus(409);
    }

    public function test_a_signed_in_person_joins_a_second_school(): void
    {
        [$first, $second] = [$this->makeSchool(), $this->makeSchool()];
        $teacher = $this->memberOf($first, User::factory()->create(['email' => 'halima@example.com']));
        ['token' => $token] = $this->invite($second);

        $this->actingAs($teacher)->fromApp()
            ->postJson('/api/v1/invitations/accept', ['invitation' => $token])
            ->assertOk()
            ->assertJsonCount(2, 'schools');
    }

    public function test_an_archived_membership_is_brought_back_not_duplicated(): void
    {
        $school = $this->makeSchool();
        $user = $this->memberOf($school);
        $this->inSchool($school, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail()->delete());
        ['token' => $token] = $this->invite($school, ['email' => null]);

        $this->actingAs($user)->fromApp()->postJson('/api/v1/invitations/accept', ['invitation' => $token])->assertOk();

        $this->assertSame(1, $this->inSchool($school, fn () => Membership::query()->withTrashed()->where('user_id', $user->id)->count()));
        $this->assertTrue($user->fresh()?->isMemberOf($school));
    }

    public function test_without_email_or_phone_a_username_is_required(): void
    {
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school, ['email' => null]);

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'A', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertStatus(422)->assertJsonValidationErrors('username');
    }

    public function test_bad_passwords_and_usernames_are_refused(): void
    {
        User::factory()->create(['username' => 'taken.name']);
        $school = $this->makeSchool();
        ['token' => $token] = $this->invite($school, ['email' => null]);

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'A', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'A', 'username' => 'taken.name', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertStatus(422)->assertJsonValidationErrors('username');

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'A', 'username' => 'TAKEN.Name', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertStatus(422)->assertJsonValidationErrors('username');

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'A', 'username' => '9-bad', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertStatus(422);

        $this->assertGuest();
    }
}
