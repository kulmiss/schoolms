<?php

declare(strict_types=1);

namespace Modules\Notifications\Tests;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Notify\Channel;
use App\Notify\Message;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Notify\Notifier;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Mockery;
use Modules\Notifications\Channels\WebPushFactory;
use Modules\Notifications\Credits;
use Modules\Notifications\Mail\NotificationMail;
use Modules\Notifications\Models\NotificationDelivery;
use Modules\Notifications\Models\PushSubscription;
use Modules\Notifications\Models\UserNotification;
use Modules\Notifications\Outbox;
use Tests\TestCase;

/** The notifications core (Phase 6 step 1): who is told, how, and what it costs (D118, D119). */
final class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['email' => 'owner@example.test', 'phone' => '+254700000001']));
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['email' => 'parent@example.test', 'phone' => '0712 345 678']));
        $types = app(NotificationTypes::class);
        $types->register(new NotificationType('test.news', 'test.news', 'staff', [Channel::APP, Channel::EMAIL]));
        $types->register(new NotificationType('test.child', 'test.child', 'parent', [Channel::APP, Channel::EMAIL, Channel::SMS],
            [Channel::APP, Channel::PUSH, Channel::EMAIL, Channel::SMS, Channel::WHATSAPP]));
        config(['schoolms.notifications.fake' => false, 'services.twilio.account_sid' => 'AC'.str_repeat('1', 32), 'services.twilio.auth_token' => 'platform-token',
            'services.twilio.sms_from' => '+15550001111', 'services.twilio.whatsapp_from' => '+15550002222']);
        $this->actingAs($this->owner)->fromApp();
    }

    /**
     * @param  list<User>  $to
     */
    private function tell(string $type, array $to, string $body = 'Text'): int
    {
        return $this->inSchool($this->school, fn (): int => app(Notifier::class)->send($type, array_map(fn (User $u): int => $u->id, $to),
            new Message('Hello', $body, '/today')));
    }

    /**
     * @return array<string, string> channel => status
     */
    private function deliveries(User $user): array
    {
        return $this->inSchool($this->school, fn (): array => NotificationDelivery::query()
            ->whereIn('notification_id', UserNotification::query()->where('user_id', $user->id)->select('id'))->orderBy('channel')
            ->pluck('status', 'channel')->all());
    }

    private function settings(array $channels): void
    {
        $this->putJson('/api/v1/notifications/school', $channels + ['push' => true, 'email' => true, 'sms' => false, 'whatsapp' => false])->assertOk();
    }

    public function test_only_active_members_are_told_and_only_where_they_can_be_reached(): void
    {
        $stranger = User::factory()->create();
        $gone = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $gone->id)->update(['status' => 'suspended']));
        $unconfirmed = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->unverified()->create());

        $this->assertSame(2, $this->tell('test.news', [$this->owner, $unconfirmed, $stranger, $gone, $this->owner]));
        // The bell always; email only to a confirmed address.
        $this->assertSame(['email' => 'waiting'], $this->deliveries($this->owner));
        $this->assertSame([], $this->deliveries($unconfirmed));
        $this->assertSame(0, UserNotification::query()->withoutGlobalScopes()->where('user_id', $stranger->id)->count());

        // The school turns email off: only the bell.
        $this->settings(['email' => false]);
        $this->tell('test.news', [$unconfirmed, $this->owner]);
        $this->assertSame(1, NotificationDelivery::query()->withoutGlobalScopes()->where('channel', 'email')->count(), 'no second email');
        $this->assertSame(2, UserNotification::query()->withoutGlobalScopes()->where('user_id', $this->owner->id)->count());
    }

    public function test_each_person_chooses_per_kind_and_channel(): void
    {
        $this->settings(['sms' => true]);
        $this->switchTo($this->parent)->fromApp();
        $table = $this->getJson('/api/v1/notifications/preferences')->assertOk()->json();
        // A parent sees only the kinds for parents; the defaults are ticked.
        $kinds = array_column($table['data'], 'type');
        $this->assertContains('test.child', $kinds);
        $this->assertNotContains('test.news', $kinds);
        $this->assertNotContains('security.pin_locked', $kinds);
        $child = collect($table['data'])->firstWhere('type', 'test.child');
        $this->assertSame(['app' => true, 'push' => false, 'email' => true, 'sms' => true, 'whatsapp' => false], $child['channels']);

        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.child', 'channel' => 'email', 'enabled' => false])->assertOk();
        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.child', 'channel' => 'app', 'enabled' => false])->assertUnprocessable();
        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.news', 'channel' => 'email', 'enabled' => false])->assertUnprocessable();

        // The parent's phone "0712 345 678" is not in international form: no SMS either.
        $this->tell('test.child', [$this->parent]);
        $this->assertSame([], $this->deliveries($this->parent));
        $this->parent->update(['phone' => '+254 712 345 678']);
        $this->tell('test.child', [$this->parent]);
        $this->assertSame(['sms' => 'waiting'], $this->deliveries($this->parent));
    }

    public function test_the_bell_shows_only_my_notifications(): void
    {
        $this->tell('test.news', [$this->owner]);
        $this->tell('test.child', [$this->parent]);
        $mine = $this->getJson('/api/v1/notifications')->assertOk()->json();
        $this->assertSame([1, 'Hello', '/today', false], [$mine['unread'], $mine['data'][0]['title'], $mine['data'][0]['url'], $mine['data'][0]['read']]);
        $theirs = $this->inSchool($this->school, fn () => UserNotification::query()->where('user_id', $this->parent->id)->value('ulid'));
        $this->postJson("/api/v1/notifications/$theirs/read")->assertNotFound();
        $this->postJson('/api/v1/notifications/'.$mine['data'][0]['id'].'/read')->assertOk();
        $this->assertSame(0, $this->getJson('/api/v1/notifications/unread')->json('unread'));
        $this->switchTo($this->parent)->fromApp();
        $this->assertSame(1, $this->getJson('/api/v1/notifications/unread')->json('unread'));
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->getJson('/api/v1/notifications/unread')->json('unread'));
    }

    public function test_test_servers_and_demo_schools_never_send(): void
    {
        Mail::fake();
        config(['schoolms.notifications.fake' => true]);
        $this->tell('test.news', [$this->owner]);
        app(Outbox::class)->run();
        $this->assertSame(['email' => 'skipped'], $this->deliveries($this->owner));

        config(['schoolms.notifications.fake' => false]);
        $this->school->forceFill(['is_demo' => true])->save();
        $this->tell('test.news', [$this->owner]);
        app(Outbox::class)->run();
        Mail::assertNothingSent();
        $this->assertSame(0, $this->inSchool($this->school, fn () => NotificationDelivery::query()->where('status', '!=', 'skipped')->count()));
    }

    public function test_emails_go_out_within_the_hourly_limit(): void
    {
        Mail::fake();
        config(['schoolms.notifications.email_per_hour' => 2]);

        foreach (range(1, 3) as $i) {
            $this->tell('test.news', [$this->owner], "Message $i");
        }

        $this->assertSame(['push' => 0, 'email' => 2, 'sms' => 0, 'whatsapp' => 0], app(Outbox::class)->run());
        Mail::assertSent(NotificationMail::class, 2);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m): bool => $m->hasTo('owner@example.test'));
        // Next run, same hour: nothing more.
        $this->assertSame(0, app(Outbox::class)->run()['email']);
        $this->travel(61)->minutes();
        $this->assertSame(1, app(Outbox::class)->run()['email']);
        Mail::assertSent(NotificationMail::class, 3);
    }

    public function test_sms_needs_credits_and_failures_give_them_back(): void
    {
        Http::fake(['api.twilio.com/*' => Http::sequence()->push(['sid' => 'SM1'], 201)->push(['message' => 'Invalid To number'], 400)
            ->push(['message' => 'Down'], 503)->push(['sid' => 'SM2'], 201)]);
        $this->settings(['sms' => true]);
        $this->parent->update(['phone' => '+254712345678']);
        $credits = fn (): int => app(Credits::class)->balance($this->school->id);
        $sms = fn (): ?NotificationDelivery => $this->inSchool($this->school, fn () => NotificationDelivery::query()->where('channel', 'sms')->latest('id')->first());

        // No credits: not sent.
        $this->tell('test.child', [$this->parent]);
        app(Outbox::class)->run();
        $this->assertSame(['skipped', 'No credits left.'], [$sms()?->status, $sms()?->note]);
        Http::assertNothingSent();

        // The Super Admin adds 10 credits.
        $this->switchTo(User::factory()->create(['platform_role' => 'billing', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]))->fromApp();
        $this->postJson('/api/v1/platform/schools/'.$this->school->ulid.'/credits', ['amount' => 10, 'note' => 'Paid by M-Pesa'])->assertOk()->assertJsonPath('balance', 10);
        $this->postJson('/api/v1/platform/schools/'.$this->school->ulid.'/credits', ['amount' => -11, 'note' => 'Too much'])->assertUnprocessable();
        $this->switchTo(User::factory()->create(['platform_role' => 'support', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]))->fromApp();
        $this->postJson('/api/v1/platform/schools/'.$this->school->ulid.'/credits', ['amount' => 10, 'note' => 'x'])->assertForbidden();

        // Sent: 1 credit; Twilio got the right message from the platform account.
        $this->tell('test.child', [$this->parent], 'Amina was absent today.');
        app(Outbox::class)->run();
        $this->assertSame(['sent', 1], [$sms()?->status, $sms()?->credits]);
        $this->assertSame(9, $credits());
        Http::assertSent(fn (HttpRequest $r): bool => str_contains($r->url(), '/Accounts/AC'.str_repeat('1', 32).'/Messages.json')
            && $r['To'] === '+254712345678' && $r['From'] === '+15550001111' && $r['Body'] === "Hello\nAmina was absent today.");

        // A wrong number: failed at once, credit back.
        $this->tell('test.child', [$this->parent]);
        app(Outbox::class)->run();
        $this->assertSame(['failed', 0, 9], [$sms()?->status, $sms()?->credits, $credits()]);

        // Twilio down: tried again next minute (credit back meanwhile), then sent.
        $this->tell('test.child', [$this->parent], str_repeat('a', 161));
        app(Outbox::class)->run();
        $this->assertSame(['waiting', 1, 9], [$sms()?->status, $sms()?->attempts, $credits()]);
        app(Outbox::class)->run();
        // 167 characters with the title: 2 parts.
        $this->assertSame(['sent', 2, 7], [$sms()?->status, $sms()?->credits, $credits()]);
    }

    public function test_the_owner_may_use_the_schools_own_twilio_account(): void
    {
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM9'], 201)]);
        $this->settings(['whatsapp' => true]);
        $this->parent->update(['phone' => '+254712345678']);
        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.news', 'channel' => 'email', 'enabled' => true])->assertOk();
        $account = ['account_sid' => 'AC'.str_repeat('a', 32), 'auth_token' => 'own-secret-token-123', 'whatsapp_from' => '+254799000000'];

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp();
        $this->getJson('/api/v1/notifications/school')->assertOk()->assertJsonPath('can_edit_provider', false);
        $this->putJson('/api/v1/notifications/school/provider', $account)->assertForbidden();

        // Even a role given the right is refused: the owner is checked inside too.
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::PRINCIPAL)->firstOrFail();
            $role->update(['permissions' => [...$role->permissions, 'notifications.provider']]);
        });
        app(Access::class)->flush();
        $this->switchTo($this->withRole($this->school, DefaultRoles::PRINCIPAL))->fromApp();
        $this->putJson('/api/v1/notifications/school/provider', $account)->assertForbidden()
            ->assertJsonPath('message', "Only the owner sets the school's own SMS account.");
        $this->deleteJson('/api/v1/notifications/school/provider')->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->putJson('/api/v1/notifications/school/provider', ['sms_from' => '0712'] + $account)->assertUnprocessable();
        $saved = $this->putJson('/api/v1/notifications/school/provider', $account)->assertOk()->json();
        $this->assertSame(['account_sid' => $account['account_sid'], 'sms_from' => null, 'whatsapp_from' => '+254799000000'], $saved['provider']);
        $this->assertStringNotContainsString('own-secret-token-123', (string) json_encode($saved));
        $this->assertNotSame('own-secret-token-123', $this->inSchool($this->school, fn () => \DB::table('message_providers')->value('auth_token')), 'encrypted');

        // Parents choose WhatsApp; it goes through the school's own account, no credits needed.
        $this->switchTo($this->parent)->fromApp();
        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.child', 'channel' => 'whatsapp', 'enabled' => true])->assertOk();
        $this->tell('test.child', [$this->parent]);
        app(Outbox::class)->run();
        $this->assertSame('sent', $this->deliveries($this->parent)['whatsapp'] ?? null);
        $this->assertSame(0, app(Credits::class)->balance($this->school->id));
        Http::assertSent(fn (HttpRequest $r): bool => str_contains($r->url(), '/Accounts/AC'.str_repeat('a', 32).'/') && $r['To'] === 'whatsapp:+254712345678'
            && $r['From'] === 'whatsapp:+254799000000' && $r->hasHeader('Authorization', 'Basic '.base64_encode($account['account_sid'].':own-secret-token-123')));
    }

    public function test_push_goes_to_the_persons_devices_and_forgets_gone_ones(): void
    {
        $this->putJson('/api/v1/notifications/preferences', ['type' => 'test.news', 'channel' => 'push', 'enabled' => true])->assertOk();
        $device = fn (string $id): array => ['endpoint' => "https://push.example.test/$id", 'keys' => ['p256dh' => 'BKey'.$id, 'auth' => 'Auth'.$id]];
        $this->postJson('/api/v1/notifications/push', ['endpoint' => 'http://insecure.test/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertUnprocessable();
        $this->postJson('/api/v1/notifications/push', $device('phone'))->assertCreated();
        $this->postJson('/api/v1/notifications/push', $device('laptop'))->assertCreated();
        $this->postJson('/api/v1/notifications/push', $device('laptop'))->assertCreated();
        $this->assertSame(2, PushSubscription::query()->where('user_id', $this->owner->id)->count());

        $push = Mockery::mock(WebPush::class);
        $push->shouldReceive('queueNotification')->twice();
        $report = fn (string $id, int $status): MessageSentReport => new MessageSentReport(new PsrRequest('POST', "https://push.example.test/$id"),
            new PsrResponse($status), $status === 201);
        $push->shouldReceive('flush')->once()->andReturn((fn () => yield from [$report('phone', 201), $report('laptop', 410)])());
        $factory = Mockery::mock(WebPushFactory::class);
        $factory->shouldReceive('make')->andReturn($push);
        $this->app->instance(WebPushFactory::class, $factory);

        $this->tell('test.news', [$this->owner]);
        app(Outbox::class)->run();
        $this->assertSame('sent', $this->deliveries($this->owner)['push'] ?? null);
        // The laptop's browser said "gone": forgotten.
        $this->assertSame(['https://push.example.test/phone'], PushSubscription::query()->pluck('endpoint')->all());

        $this->deleteJson('/api/v1/notifications/push', ['endpoint' => 'https://push.example.test/phone'])->assertOk();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_only_people_who_manage_notifications_change_the_school_channels(): void
    {
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->getJson('/api/v1/notifications/school')->assertForbidden();
        $this->getJson('/api/v1/notifications/preferences')->assertOk();
        $this->switchTo($this->owner)->fromApp();
        $this->settings(['sms' => true, 'push' => false]);
        $this->assertSame(['push' => false, 'email' => true, 'sms' => true, 'whatsapp' => false], $this->getJson('/api/v1/notifications/school')->json('channels'));
    }

    public function test_sms_parts_are_counted_like_the_phone_network_does(): void
    {
        $this->assertSame([1, 1, 2, 1, 2, 1, 1, 2, 3], array_map(fn (string $t): int => Credits::smsParts($t), ['hi', str_repeat('a', 160), str_repeat('a', 161),
            str_repeat('^', 80), str_repeat('^', 81), 'ሰላም', str_repeat('ሰ', 70), str_repeat('ሰ', 71), str_repeat('a', 307)]));
    }

    public function test_each_person_reads_it_in_their_own_language(): void
    {
        app('translator')->addLines(['notify.title' => 'Hello :name', 'notify.body' => ':name was absent on :date.'], 'en', '*');
        app('translator')->addLines(['notify.title' => 'Bonjour :name', 'notify.body' => ':name était absent le :date.'], 'fr', '*');
        $this->parent->update(['locale' => 'fr']);
        $this->owner->update(['locale' => null]);
        $long = str_repeat('x', 200);

        $count = $this->inSchool($this->school, fn (): int => app(Notifier::class)->send('test.child', [$this->owner->id, $this->parent->id],
            Message::lang('notify.title', 'notify.body', ['name' => 'Amina', 'date' => '03/12/2026'], '/today')));
        $this->inSchool($this->school, fn () => app(Notifier::class)->send('test.child', [$this->owner->id],
            Message::lang('notify.title', 'notify.body', ['name' => $long, 'date' => 'x'])));

        $this->assertSame(2, $count);
        $texts = $this->inSchool($this->school, fn (): array => UserNotification::query()->orderBy('id')->get()
            ->map(fn (UserNotification $n): array => [$n->user_id, $n->title, $n->body])->all());
        // No language of their own: the school's (en).
        $this->assertSame([$this->owner->id, 'Hello Amina', 'Amina was absent on 03/12/2026.'], $texts[0]);
        $this->assertSame([$this->parent->id, 'Bonjour Amina', 'Amina était absent le 03/12/2026.'], $texts[1]);
        // A long name never breaks sending: the title is cut to 120 characters.
        $this->assertSame(120, mb_strlen($texts[2][1]));
        $this->assertStringEndsWith('…', $texts[2][1]);
    }

    public function test_a_translated_message_needs_its_keys(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Message::lang('', 'notify.body');
    }

    public function test_kinds_of_a_switched_off_module_are_not_shown_or_sent(): void
    {
        app(NotificationTypes::class)->register(new NotificationType('test.gate', 'test.gate', 'parent', [Channel::APP], feature: 'fees'));
        $this->switchTo($this->parent)->fromApp();
        $kinds = fn (): array => array_column($this->getJson('/api/v1/notifications/preferences')->assertOk()->json('data'), 'type');
        $this->assertContains('test.gate', $kinds());
        $this->assertSame(1, $this->tell('test.gate', [$this->parent]));

        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->assertNotContains('test.gate', $kinds());
        $this->assertContains('test.child', $kinds());
        $this->assertSame(0, $this->tell('test.gate', [$this->parent]));
        $this->assertSame(1, $this->tell('test.child', [$this->parent]));
    }
}
