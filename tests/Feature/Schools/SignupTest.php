<?php

declare(strict_types=1);

namespace Tests\Feature\Schools;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Schools\SchoolCodes;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class SignupTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'school_name' => 'Bright Future Academy',
            'country' => 'ET',
            'currency' => 'ETB',
            'timezone' => 'Africa/Addis_Ababa',
            'calendar' => 'ethiopian',
            'name' => 'Abebe Kebede',
            'email' => 'Abebe@Example.com',
            'password' => 'good-password',
            'password_confirmation' => 'good-password',
        ];
    }

    public function test_a_school_signs_up_and_is_ready_to_use(): void
    {
        Notification::fake();

        $json = $this->fromApp()->postJson('/api/v1/signup', $this->form())->assertCreated()->json();

        $owner = User::query()->where('email', 'abebe@example.com')->firstOrFail();
        $school = School::query()->where('owner_id', $owner->id)->firstOrFail();

        $this->assertSame('BFA', $school->code);
        $this->assertSame('ethiopian', $school->calendar);
        $this->assertSame(Plan::query()->where('key', 'free')->value('id'), $school->plan_id);
        $this->assertSame($school->ulid, $json['current_school']);
        $this->assertTrue($json['access']['is_owner']);
        $this->assertAuthenticatedAs($owner);
        $this->inSchool($school, function (): void {
            $this->assertSame(1, Branch::query()->where('is_main', true)->count());
            $this->assertSame(8, Role::query()->count());
        });
        Notification::assertSentTo($owner, VerifyEmail::class);
    }

    public function test_the_email_link_verifies_the_email(): void
    {
        $this->fromApp()->postJson('/api/v1/signup', $this->form())->assertCreated();
        $owner = User::query()->where('email', 'abebe@example.com')->firstOrFail();
        $this->assertNull($owner->email_verified_at);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $owner->ulid, 'hash' => sha1('abebe@example.com')]);
        $this->get($url)->assertRedirect('/?verified=1');

        $this->assertNotNull($owner->fresh()?->email_verified_at);
        $this->get('/email/verify/'.$owner->ulid.'/'.sha1('abebe@example.com'))->assertForbidden();
    }

    public function test_one_account_can_own_only_one_school(): void
    {
        $this->fromApp()->postJson('/api/v1/signup', $this->form())->assertCreated();

        $this->fromApp()->postJson('/api/v1/signup', ['school_name' => 'Second School'] + $this->form())->assertStatus(409);
        $this->assertSame(1, School::query()->count());
    }

    public function test_a_signed_in_teacher_can_start_their_own_school(): void
    {
        $teacher = $this->memberOf($this->makeSchool());

        $this->actingAs($teacher)->fromApp()->postJson('/api/v1/signup', [
            'school_name' => 'Evening Tuition Centre', 'country' => 'KE', 'currency' => 'KES',
            'timezone' => 'Africa/Nairobi', 'calendar' => 'gregorian',
        ])->assertCreated()->assertJsonCount(2, 'schools');
    }

    public function test_bad_input_is_refused(): void
    {
        $this->fromApp()->postJson('/api/v1/signup', $this->form(['country' => 'XX']))->assertJsonValidationErrors('country');
        $this->fromApp()->postJson('/api/v1/signup', $this->form(['currency' => 'ABC']))->assertJsonValidationErrors('currency');
        $this->fromApp()->postJson('/api/v1/signup', $this->form(['timezone' => 'Mars/Base']))->assertJsonValidationErrors('timezone');
        $this->fromApp()->postJson('/api/v1/signup', $this->form(['calendar' => 'lunar']))->assertJsonValidationErrors('calendar');
        $this->fromApp()->postJson('/api/v1/signup', $this->form(['password' => 'short', 'password_confirmation' => 'short']))->assertJsonValidationErrors('password');

        User::factory()->create(['email' => 'abebe@example.com']);
        $this->fromApp()->postJson('/api/v1/signup', $this->form())->assertJsonValidationErrors('email');

        $this->assertSame(0, School::query()->count());
    }

    public function test_school_codes_are_short_and_unique(): void
    {
        $codes = new SchoolCodes;
        $this->assertSame('BFA', $codes->forName('Bright Future Academy'));

        $this->makeSchool(['code' => 'BFA']);
        $this->makeSchool(['code' => 'BFA2']);
        $this->assertSame('BFA3', $codes->forName('Bright future academy'));
        $this->assertSame('ALPH', $codes->forName('Alpha'));
        $this->assertSame('EAS', $codes->forName('École Ali Sabieh'));
    }
}
