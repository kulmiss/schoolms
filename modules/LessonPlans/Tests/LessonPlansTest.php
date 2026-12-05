<?php

declare(strict_types=1);

namespace Modules\LessonPlans\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Notifications\Models\UserNotification;
use Tests\TestCase;

/** Lesson plans: own classes, one per week, approval switch, review (Phase 7 step 4, D159). */
final class LessonPlansTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    private User $teacher;

    private User $other;

    private Section $a;

    private Section $b;

    private Subject $maths;

    private Subject $art;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 21 October 2026; the school week starts on Monday.
        $this->travelTo(CarbonImmutable::parse('2026-10-21 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'week_start' => 1, 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL, User::factory()->create(['name' => 'Grace Principal']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->other = $this->withRole($this->school, DefaultRoles::TEACHER);

        $this->inSchool($this->school, function (): void {
            $class = SchoolClass::factory()->create(['name' => 'Grade 7']);
            $this->a = Section::factory()->create(['class_id' => $class->id, 'name' => 'A']);
            $this->b = Section::factory()->create(['class_id' => $class->id, 'name' => 'B']);
            $this->maths = Subject::factory()->create(['name' => 'Mathematics']);
            $this->art = Subject::factory()->create(['name' => 'Art']);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $this->maths->id]);
            ClassSubject::factory()->create(['class_id' => $class->id, 'subject_id' => $this->art->id]);
            TeacherAssignment::query()->create(['membership_id' => Membership::query()->where('user_id', $this->teacher->id)->value('id'),
                'section_id' => $this->a->id, 'subject_id' => $this->maths->id]);
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function write(array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/lesson-plans', $extra + ['section' => $this->a->ulid, 'subject' => $this->maths->ulid, 'week_of' => '2026-10-23',
            'topic' => 'Fractions', 'objectives' => 'Add simple fractions.', 'activities' => 'Pizza slices', 'resources' => null, 'assessment' => 'Quiz']);
    }

    public function test_a_teacher_plans_for_what_they_teach_once_a_week(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->assertSame([['id' => $this->a->ulid, 'name' => 'Grade 7 A', 'subjects' => [['id' => $this->maths->ulid, 'name' => 'Mathematics']]]],
            $this->getJson('/api/v1/lesson-plans/options')->assertOk()->json('sections'));
        $this->assertSame('2026-10-19', $this->getJson('/api/v1/lesson-plans/options')->json('this_week'));

        // Friday 23 October belongs to the week of Monday 19 October.
        $id = $this->write()->assertCreated()->assertJsonPath('week_of', '2026-10-19')->assertJsonPath('status', 'draft')->json('id');
        $this->write(['week_of' => '2026-10-19'])->assertUnprocessable()
            ->assertJsonPath('errors.week_of.0', 'There is already a plan for this class, subject and week.');
        $this->write(['week_of' => '2026-10-26'])->assertCreated();
        $this->write(['section' => $this->b->ulid])->assertUnprocessable()->assertJsonPath('errors.section.0', 'You may only plan for what you teach.');
        $this->write(['subject' => $this->art->ulid])->assertUnprocessable();
        $this->write(['topic' => '  '])->assertUnprocessable();
        $this->putJson("/api/v1/lesson-plans/$id", ['section' => $this->a->ulid, 'subject' => $this->maths->ulid, 'week_of' => '2026-10-19',
            'topic' => 'Fractions and decimals'])->assertOk()->assertJsonPath('topic', 'Fractions and decimals')->assertJsonPath('objectives', null);

        // Others cannot see or change it; with approval off there is nothing to send.
        $this->postJson("/api/v1/lesson-plans/$id/submit")->assertUnprocessable()->assertJsonPath('errors.plan.0', 'Plans do not need approval in this school.');
        $this->switchTo($this->other)->fromApp();
        $this->getJson("/api/v1/lesson-plans/$id")->assertNotFound();
        $this->putJson("/api/v1/lesson-plans/$id", ['section' => $this->a->ulid, 'subject' => $this->maths->ulid, 'week_of' => '2026-10-19',
            'topic' => 'Mine now'])->assertForbidden();
        $this->deleteJson("/api/v1/lesson-plans/$id")->assertForbidden();
        $this->getJson('/api/v1/lesson-plans?all=1')->assertForbidden();

        // The principal sees all plans of the school.
        $this->switchTo($this->principal)->fromApp();
        $this->assertSame(['Fractions', 'Fractions and decimals'], array_column($this->getJson('/api/v1/lesson-plans?all=1')->assertOk()->json('data'), 'topic'));
        $this->assertSame(['Fractions and decimals'], array_column($this->getJson('/api/v1/lesson-plans?all=1&week=2026-10-21')->json('data'), 'topic'));
    }

    public function test_with_approval_on_plans_are_sent_reviewed_and_returned(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->putJson('/api/v1/lesson-plans/settings', ['approval' => true])->assertForbidden();
        $this->switchTo($this->principal)->fromApp();
        $this->putJson('/api/v1/lesson-plans/settings', ['approval' => true])->assertOk()->assertJsonPath('approval', true);

        $this->switchTo($this->teacher)->fromApp();
        $id = $this->write()->json('id');
        $this->postJson("/api/v1/lesson-plans/$id/submit")->assertOk();
        $this->postJson("/api/v1/lesson-plans/$id/submit")->assertUnprocessable()->assertJsonPath('errors.plan.0', 'This plan was already sent.');
        $this->assertSame(['Lesson plan to approve: Tom Teacher'], $this->inSchool($this->school, fn (): array => UserNotification::query()
            ->where('user_id', $this->principal->id)->pluck('title')->all()));
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => true])->assertForbidden();

        $this->switchTo($this->principal)->fromApp();
        $this->assertSame(['Fractions'], array_column($this->getJson('/api/v1/lesson-plans?all=1&status=submitted')->json('data'), 'topic'));
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => false])->assertUnprocessable()->assertJsonPath('errors.note.0', 'Say what to change.');
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => false, 'note' => 'Add a group task.'])->assertOk();
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => true])->assertUnprocessable();

        $this->switchTo($this->teacher)->fromApp();
        $this->getJson("/api/v1/lesson-plans/$id")->assertJsonPath('status', 'returned')->assertJsonPath('review_note', 'Add a group task.')
            ->assertJsonPath('reviewed_by', 'Grace Principal');
        $this->postJson("/api/v1/lesson-plans/$id/submit")->assertOk();
        $this->switchTo($this->principal)->fromApp();
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => true, 'note' => 'Good'])->assertOk();

        // Changing an approved plan sends it back to draft.
        $this->switchTo($this->teacher)->fromApp();
        $this->assertSame(['Your lesson plan needs changes', 'Your lesson plan is approved'], $this->inSchool($this->school, fn (): array => UserNotification::query()
            ->where('user_id', $this->teacher->id)->orderBy('id')->pluck('title')->all()));
        $this->putJson("/api/v1/lesson-plans/$id", ['section' => $this->a->ulid, 'subject' => $this->maths->ulid, 'week_of' => '2026-10-19',
            'topic' => 'Fractions again'])->assertOk()->assertJsonPath('status', 'draft');
    }

    public function test_nobody_approves_their_own_plan(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $this->putJson('/api/v1/lesson-plans/settings', ['approval' => true])->assertOk();
        // The principal may plan for any class.
        $id = $this->write(['section' => $this->b->ulid, 'subject' => $this->art->ulid])->assertCreated()->json('id');
        $this->postJson("/api/v1/lesson-plans/$id/submit")->assertOk();
        $this->postJson("/api/v1/lesson-plans/$id/review", ['approve' => true])->assertUnprocessable()
            ->assertJsonPath('errors.plan.0', 'Someone else must look at your own plan.');
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'lessonplans', false);
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/lesson-plans')->assertForbidden();
    }
}
