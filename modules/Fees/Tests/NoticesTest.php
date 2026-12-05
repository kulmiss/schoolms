<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\FeeReminderRun;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use RuntimeException;
use Tests\TestCase;

/** Parents hear about receipts and fee reminders (Phase 6, D96, D113). */
final class NoticesTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        $this->school->update(['date_format' => 'DD/MM/YYYY']);
        // Grade 1: Term 1 15,000.00 (due 2026-09-05), Term 2 15,000.50 (2027-01-05), Term 3 14,999.50 (2027-04-20).
        $this->terms()->assertOk();
        // Amina's mother has an account; Brian has no parent with one.
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->inSchool($this->school, function (): void {
            $amina = Student::query()->where('ulid', $this->students['Amina'])->value('id');
            StudentGuardian::factory()->create(['student_id' => $amina, 'guardian_id' => Guardian::factory()->create(['user_id' => $this->parent->id])->id]);
        });
    }

    /**
     * @return list<string> "type | title | body"
     */
    private function told(): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $this->parent->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): string => "$n->type | $n->title | $n->body")->all());
    }

    private function pay(string $name, string $amount): void
    {
        $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments', ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
    }

    public function test_parents_get_the_receipt_of_their_own_child_only(): void
    {
        $this->pay('Amina', '1000');
        $this->pay('Brian', '500');

        $this->assertSame(['fees.receipt | Payment received: Amina Otieno | 1,000.00 KES received for Amina Otieno. Receipt MAIN-000001. '
            .'Still to pay: 44,000.00 KES.'], $this->told());
    }

    public function test_a_failing_notice_never_blocks_a_payment(): void
    {
        $this->app->instance(Notifier::class, new class implements Notifier
        {
            public function send(string $type, array $userIds, Message $message): int
            {
                throw new RuntimeException('Notifications are down.');
            }
        });

        $this->pay('Amina', '1000');
        $this->assertSame('44000.00', $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertOk()->json('totals.balance'));
    }

    public function test_reminders_go_out_once_a_day_in_the_schools_morning(): void
    {
        // 12 September, 7 days after Term 1 was due. Before 8 in Nairobi: not yet.
        $this->travelTo(CarbonImmutable::parse('2026-09-12 07:59:00', 'Africa/Nairobi'));
        $this->artisan('fees:send-reminders')->expectsOutput('Parents told: 0')->assertSuccessful();

        $this->travelTo(CarbonImmutable::parse('2026-09-12 08:00:00', 'Africa/Nairobi'));
        $this->artisan('fees:send-reminders')->expectsOutput('Parents told: 1')->assertSuccessful();
        $this->artisan('fees:send-reminders')->expectsOutput('Parents told: 0')->assertSuccessful();
        $this->assertSame(['fees.reminder | Fee reminder: Amina Otieno | 15,000.00 KES to pay for Amina Otieno. It was due on 05/09/2026.'], $this->told());
        // Brian is due one too, but nobody can be told.
        $this->assertSame([['2026-09-12', 1, 1]], $this->inSchool($this->school, fn (): array => FeeReminderRun::query()->get()
            ->map(fn (FeeReminderRun $r): array => [$r->day->toDateString(), $r->students, $r->parents])->all()));

        // 7 days before Term 2 (due 2027-01-05): only what is due a reminder that day.
        $this->travelTo(CarbonImmutable::parse('2026-12-29 09:30:00', 'Africa/Nairobi'));
        $this->artisan('fees:send-reminders')->expectsOutput('Parents told: 1')->assertSuccessful();
        $this->assertSame('fees.reminder | Fee reminder: Amina Otieno | 15,000.50 KES to pay for Amina Otieno by 05/01/2027.', $this->told()[1]);
    }

    public function test_no_reminders_when_fees_are_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->travelTo(CarbonImmutable::parse('2026-09-12 09:00:00', 'Africa/Nairobi'));

        $this->artisan('fees:send-reminders')->expectsOutput('Parents told: 0')->assertSuccessful();
        $this->assertSame([], $this->told());
        $this->assertSame(0, $this->inSchool($this->school, fn (): int => FeeReminderRun::query()->count()));
    }
}
