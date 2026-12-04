<?php

declare(strict_types=1);

namespace Modules\Fraud\Tests;

use App\Access\DefaultRoles;
use App\Activity\ActivityLog;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Fraud\FraudAlarm;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fraud\Models\FraudAlert;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Student;
use Tests\TestCase;

/** Fraud alerts (D163): the rules, the school's limits, who hears, the owner's page. */
final class FraudTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->cashier = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->actingAs($this->owner)->fromApp();
    }

    private function alarm(): FraudAlarm
    {
        return app(FraudAlarm::class);
    }

    /**
     * @return list<string>
     */
    private function kinds(): array
    {
        return $this->inSchool($this->school, fn (): array => FraudAlert::query()->orderBy('id')->pluck('kind')->all());
    }

    public function test_a_big_mark_change_is_more_than_the_limit(): void
    {
        $this->inSchool($this->school, function (): void {
            $this->assertFalse($this->alarm()->isBigMarkChange(20.0, false), 'Exactly 20 points is not more than 20.');
            $this->assertFalse($this->alarm()->isBigMarkChange(20.000000000001, false), 'Division noise.');
            $this->assertTrue($this->alarm()->isBigMarkChange(20.5, false));
            $this->assertTrue($this->alarm()->isBigMarkChange(0.0, true), 'Pass to fail on a words scale.');
            $this->alarm()->markChanged($this->cashier, 'CAT 1 · Maths · Amina', 20.0, false);
            $this->alarm()->markChanged($this->cashier, 'CAT 1 · Maths · Amina', 35.25, false);
        });
        $this->assertSame(['mark_change'], $this->kinds());
        // MySQL keeps JSON keys in its own order: compare them sorted.
        $this->inSchool($this->school, function (): void {
            $details = FraudAlert::query()->firstOrFail()->details;
            ksort($details);
            $this->assertSame(['limit' => 20, 'pass_fail' => 0, 'points' => 35.3], $details);
        });

        // The owner sets 10: now 15 points is big.
        $this->putJson('/api/v1/fraud/settings', ['mark_points' => 10, 'deletions_per_hour' => 10, 'voids_per_day' => 3])->assertOk()->assertJsonPath('mark_points', 10);
        $this->inSchool($this->school, fn () => $this->assertTrue($this->alarm()->isBigMarkChange(15.0, false)));
    }

    public function test_voids_after_closing_and_many_voids_in_a_day(): void
    {
        $this->inSchool($this->school, function (): void {
            $this->alarm()->voided($this->cashier, 'R-1 · KES 100.00 · Amina', false, 1);
            $this->alarm()->voided($this->cashier, 'R-2 · KES 50.00 · Brian', true, 2);
            // The 3rd void today: one alert; the 4th does not repeat it.
            $this->alarm()->voided($this->cashier, 'R-3', false, 3);
            $this->alarm()->voided($this->cashier, 'R-4', false, 4);
        });
        $this->assertSame(['void_after_closing', 'many_voids'], $this->kinds());
    }

    public function test_many_deletions_by_one_person_within_an_hour(): void
    {
        $delete = function (User $who, int $times): void {
            $this->inSchool($this->school, function () use ($who, $times): void {
                $this->actingAs($who);
                for ($i = 0; $i < $times; $i++) {
                    app(ActivityLog::class)->record($i % 2 === 0 ? 'student.archived' : 'diary_entry.deleted', ['type' => 'student', 'id' => null, 'label' => 'x']);
                }
            });
        };

        $delete($this->cashier, 9);
        $delete($this->owner, 5);
        $this->assertSame([], $this->kinds(), 'Nine, and two people do not add up.');
        $delete($this->cashier, 1);
        $this->assertSame(['deletions'], $this->kinds());
        $delete($this->cashier, 15);
        $this->assertSame(['deletions'], $this->kinds(), 'Once an hour.');

        // An hour later the count starts again.
        $this->travel(61)->minutes();
        $delete($this->cashier, 9);
        $this->assertSame(['deletions'], $this->kinds());
        $delete($this->cashier, 1);
        $this->assertSame(['deletions', 'deletions'], $this->kinds());

        // Other actions never count.
        $this->inSchool($this->school, fn () => FraudAlert::query()->delete());
        $this->travel(61)->minutes();
        $this->inSchool($this->school, function (): void {
            $this->actingAs($this->cashier);
            for ($i = 0; $i < 12; $i++) {
                app(ActivityLog::class)->record('student.updated', ['type' => 'student', 'id' => null, 'label' => 'x']);
            }
        });
        $this->assertSame([], $this->kinds());
    }

    public function test_real_deletions_are_counted_from_the_activity_log(): void
    {
        $this->inSchool($this->school, function (): void {
            $students = Student::factory()->count(10)->create();
            $this->actingAs($this->cashier);

            foreach ($students as $i => $student) {
                // Into the recycle bin ("archived"), the same as a delete for this check.
                $student->delete();
                $this->assertSame($i === 9 ? 1 : 0, FraudAlert::query()->where('kind', 'deletions')->count(), "After deletion $i");
            }

            $this->assertSame(['count' => 10, 'limit' => 10], FraudAlert::query()->firstOrFail()->details);
            $this->assertSame($this->cashier->name, FraudAlert::query()->firstOrFail()->user_name);
        });
    }

    public function test_the_owner_hears_and_nothing_happens_when_the_module_is_off(): void
    {
        $this->inSchool($this->school, fn () => $this->alarm()->voided($this->cashier, 'R-9', true, 1));
        $this->inSchool($this->school, function (): void {
            $this->assertSame([$this->owner->id], UserNotification::query()->where('type', 'fraud.alert')->pluck('user_id')->map(intval(...))->all());
            $this->assertStringContainsString('voided a receipt after its day was closed: R-9', (string) UserNotification::query()->value('body'));
        });

        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fraud', false);
        $this->inSchool($this->school, function (): void {
            $this->alarm()->voided($this->cashier, 'R-10', true, 5);
            $this->alarm()->markChanged($this->cashier, 'x', 90.0, false);
            // The default rule still decides what is big.
            $this->assertFalse($this->alarm()->isBigMarkChange(20.0, false));
            $this->assertTrue($this->alarm()->isBigMarkChange(21.0, false));
        });
        $this->assertSame(['void_after_closing'], $this->kinds());
    }

    public function test_the_owners_page_lists_marks_seen_and_checks_the_limits(): void
    {
        $this->inSchool($this->school, function (): void {
            $this->alarm()->voided($this->cashier, 'R-1', true, 1);
            $this->alarm()->markChanged($this->cashier, 'CAT 1', 40.0, false);
        });

        $list = $this->getJson('/api/v1/fraud/alerts')->assertOk()->assertJsonPath('unseen', 2);
        $this->assertSame(['mark_change', 'void_after_closing'], array_column($list->json('data'), 'kind'), 'Newest first.');
        $this->assertSame($this->cashier->name, $list->json('data.0.who'));
        $this->postJson('/api/v1/fraud/alerts/'.$list->json('data.0.id').'/seen')->assertOk()->assertJsonPath('seen', true);
        $this->getJson('/api/v1/fraud/alerts')->assertJsonPath('unseen', 1);
        $this->postJson('/api/v1/fraud/alerts/seen')->assertOk()->assertJsonPath('seen', 1);
        $this->getJson('/api/v1/fraud/alerts')->assertJsonPath('unseen', 0);

        $this->getJson('/api/v1/fraud/settings')->assertOk()->assertExactJson(['mark_points' => 20, 'deletions_per_hour' => 10, 'voids_per_day' => 3]);
        $this->putJson('/api/v1/fraud/settings', ['mark_points' => 0, 'deletions_per_hour' => 1, 'voids_per_day' => 101])
            ->assertJsonValidationErrors(['mark_points', 'deletions_per_hour', 'voids_per_day']);

        // Staff without the right: no page; another school never sees these alerts.
        $this->switchTo($this->cashier)->fromApp();
        $this->getJson('/api/v1/fraud/alerts')->assertForbidden();
        $this->putJson('/api/v1/fraud/settings', ['mark_points' => 50, 'deletions_per_hour' => 10, 'voids_per_day' => 3])->assertForbidden();
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->getJson('/api/v1/fraud/alerts')->assertOk()->assertJsonPath('unseen', 0)->assertJsonPath('data', []);
    }
}
