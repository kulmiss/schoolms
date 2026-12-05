<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Onboarding\OnboardingSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Fees\Models\FeeStructure;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool();
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    public function test_the_owner_gets_the_school_steps_worked_out_from_real_data(): void
    {
        $this->assertSame(
            ['core.tour' => false, 'core.setup' => false, 'students.add' => false, 'core.invite' => false, 'fees.setup' => false,
                'attendance.take' => false, 'exams.marks' => false, 'core.two_factor' => false, 'notifications.push' => false, 'core.install' => false],
            $this->steps($this->owner),
        );

        $this->school->forceFill(['setup_completed_at' => now()])->save();
        $this->inSchool($this->school, function (): void {
            Student::factory()->create();
            FeeStructure::factory()->create();
        });
        $this->withRole($this->school, DefaultRoles::TEACHER);

        $done = array_filter($this->steps($this->owner));
        $this->assertSame(['core.setup', 'students.add', 'core.invite', 'fees.setup'], array_keys($done));
    }

    public function test_a_teacher_gets_teaching_steps_and_only_their_own_work_counts(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->assertSame(['core.tour', 'attendance.take', 'exams.marks', 'core.two_factor', 'notifications.push', 'core.install'], array_keys($this->steps($teacher)));

        // Someone else's attendance does not tick the teacher's step; their own does.
        $this->inSchool($this->school, function (): void {
            AttendanceSession::factory()->create(['taken_by' => Membership::query()->where('user_id', $this->owner->id)->value('id')]);
        });
        $this->assertFalse($this->steps($teacher)['attendance.take']);

        $this->inSchool($this->school, function () use ($teacher): void {
            AttendanceSession::factory()->create(['taken_by' => Membership::query()->where('user_id', $teacher->id)->value('id'), 'on_date' => '2026-09-08']);
        });
        $this->assertTrue($this->steps($teacher)['attendance.take']);
    }

    public function test_a_parent_gets_only_the_family_steps(): void
    {
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);

        $this->assertSame(['core.tour', 'notifications.push', 'core.install'], array_keys($this->steps($parent)));
    }

    public function test_steps_of_a_module_that_is_off_are_not_shown(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);

        $this->assertArrayNotHasKey('fees.setup', $this->steps($this->owner));
    }

    public function test_the_tour_and_installing_are_saved_and_the_list_can_be_hidden(): void
    {
        $this->save(['done' => 'tour'])->assertOk()->assertJsonPath('tour_seen', true)->assertJsonPath('steps.0', ['key' => 'core.tour', 'link' => null, 'done' => true]);
        $firstSeen = $this->owner->fresh()?->tour_seen_at;
        $this->travel(1)->days();
        $this->save(['done' => 'tour'])->assertOk();
        $this->assertEquals($firstSeen, $this->owner->fresh()?->tour_seen_at, 'The first time is kept.');

        $this->save(['done' => 'install'])->assertOk();
        $this->assertTrue($this->steps($this->owner)['core.install']);

        $this->save(['hidden' => true])->assertOk()->assertJsonPath('hidden', true);
        $this->save(['hidden' => false])->assertOk()->assertJsonPath('hidden', false);

        $this->save(['done' => 'setup'])->assertUnprocessable();
    }

    public function test_the_list_can_be_saved_while_the_school_is_read_only(): void
    {
        $this->school->forceFill(['status' => School::STATUS_READ_ONLY])->save();

        $this->save(['done' => 'tour'])->assertOk();
    }

    public function test_step_keys_and_links_are_checked(): void
    {
        $steps = app(OnboardingSteps::class);

        foreach ([['Bad Key', '/x'], ['core.setup', '/x'], ['ok.key', 'no-slash']] as [$key, $link]) {
            try {
                $steps->register($key, null, null, OnboardingSteps::ANYONE, $link, 1, fn (): bool => true);
                $this->fail("Should refuse [$key] [$link].");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return array<string, bool> key => done
     */
    private function steps(User $user): array
    {
        $response = $this->actingAs($user)->fromApp()->getJson('/api/v1/onboarding')->assertOk();

        return collect($response->json('steps'))->mapWithKeys(fn (array $s): array => [$s['key'] => $s['done']])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data): TestResponse
    {
        return $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/onboarding', $data);
    }
}
