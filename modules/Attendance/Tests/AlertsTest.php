<?php

declare(strict_types=1);

namespace Modules\Attendance\Tests;

use App\Access\DefaultRoles;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** Parents hear when their child is absent or late (Phase 6, D73). */
final class AlertsTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-09-08';

    private School $school;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::TODAY.' 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'date_format' => 'DD/MM/YYYY']);
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
    }

    /**
     * @return array{0: int, 1: int} [Amina's id, Brian's id]
     */
    private function family(): array
    {
        return $this->inSchool($this->school, function (): array {
            $amina = Student::factory()->create(['first_name' => 'Amina', 'last_name' => 'Otieno']);
            $brian = Student::factory()->create(['first_name' => 'Brian', 'last_name' => 'Otieno']);
            // Mother has an account; father does not; Brian has no parent with an account.
            StudentGuardian::factory()->create(['student_id' => $amina->id, 'guardian_id' => Guardian::factory()->create(['user_id' => $this->parent->id])->id]);
            StudentGuardian::factory()->create(['student_id' => $amina->id, 'guardian_id' => Guardian::factory()->create(['user_id' => null])->id, 'relation' => 'father']);
            StudentGuardian::factory()->create(['student_id' => $brian->id, 'guardian_id' => Guardian::factory()->create(['user_id' => null])->id]);

            return [$amina->id, $brian->id];
        });
    }

    private function alert(int $student, string $kind, string $day, int $minutesAgo): int
    {
        return $this->inSchool($this->school, fn (): int => AttendanceAlert::factory()->create(['student_id' => $student, 'kind' => $kind, 'on_date' => $day,
            'created_at' => now()->subMinutes($minutesAgo)])->id);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function told(): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $this->parent->id)->orderBy('id')->get()
            ->map(fn (UserNotification $n): array => [$n->type, $n->title.' | '.$n->body])->all());
    }

    public function test_parents_hear_after_a_short_wait_and_only_once(): void
    {
        [$amina, $brian] = $this->family();
        $now = $this->alert($amina, 'absent', self::TODAY, 11);
        $fresh = $this->alert($amina, 'late', self::TODAY, 5);
        $noParent = $this->alert($brian, 'absent', self::TODAY, 30);
        $twoDays = $this->alert($amina, 'absent', '2026-09-06', 60 * 24 * 2);
        $tooOld = $this->alert($amina, 'absent', '2026-09-05', 60 * 24 * 3);

        $this->artisan('attendance:send-alerts')->expectsOutput('Parents told: 2')->assertSuccessful();

        $this->assertSame([
            ['attendance.absent', 'Amina Otieno was absent | Amina Otieno was marked absent on 08/09/2026.'],
            ['attendance.absent', 'Amina Otieno was absent | Amina Otieno was marked absent on 06/09/2026.'],
        ], $this->told());
        $sent = fn (): array => $this->inSchool($this->school, fn (): array => AttendanceAlert::query()->whereNotNull('sent_at')->orderBy('id')->pluck('id')->all());
        // Brian's (no parent to tell) and the 3-day-old one are done too; the fresh one still waits.
        $this->assertSame([$now, $noParent, $twoDays, $tooOld], $sent());

        // Again at once: nothing twice.
        $this->artisan('attendance:send-alerts')->expectsOutput('Parents told: 0')->assertSuccessful();

        // After the wait, the late mark goes out.
        $this->travel(6)->minutes();
        $this->artisan('attendance:send-alerts')->expectsOutput('Parents told: 1')->assertSuccessful();
        $this->assertSame(['attendance.late', 'Amina Otieno came late | Amina Otieno was marked late on 08/09/2026.'], $this->told()[2]);
        $this->assertContains($fresh, $sent());
    }

    public function test_each_school_tells_only_its_own_parents(): void
    {
        [$amina] = $this->family();
        $this->alert($amina, 'absent', self::TODAY, 20);
        $other = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->withRole($other, DefaultRoles::PARENT, $this->parent);

        $this->artisan('attendance:send-alerts')->expectsOutput('Parents told: 1')->assertSuccessful();

        $this->assertSame([$this->school->id], UserNotification::query()->withoutGlobalScopes()->pluck('school_id')->map(fn ($id): int => (int) $id)->all());
    }

    public function test_a_closed_school_sends_nothing(): void
    {
        [$amina] = $this->family();
        $this->alert($amina, 'absent', self::TODAY, 20);
        $this->school->update(['status' => School::STATUS_SUSPENDED]);

        $this->artisan('attendance:send-alerts')->expectsOutput('Parents told: 0')->assertSuccessful();
        $this->assertSame([], $this->told());
    }
}
