<?php

declare(strict_types=1);

namespace Modules\Portal\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Portal\PortalCard;
use App\Portal\PortalCards;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Calendar\Models\Event;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use RuntimeException;
use Tests\TestCase;

/** The parent portal: own children only, cards from the modules that are on (Phase 6 step 5). */
final class PortalTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $mother;

    private User $father;

    /** @var array<string, Student> */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'date_format' => 'DD/MM/YYYY',
            'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->mother = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Mary Otieno']));
        $this->father = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['name' => 'Joe Kamau']));

        $this->inSchool($this->school, function (): void {
            $year = AcademicYear::factory()->create(['is_current' => true]);
            $section = Section::factory()->create(['class_id' => SchoolClass::factory()->create(['name' => 'Grade 1'])->id, 'name' => 'A']);
            $mum = Guardian::factory()->create(['user_id' => $this->mother->id]);
            $dad = Guardian::factory()->create(['user_id' => $this->father->id]);

            foreach (['Zawadi' => $mum, 'Amina' => $mum, 'Brian' => $dad] as $name => $guardian) {
                $student = Student::factory()->create(['first_name' => $name, 'last_name' => 'Otieno']);
                Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'section_id' => $section->id]);
                StudentGuardian::factory()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id]);
                $this->children[$name] = $student;
            }

            Event::query()->create(['title' => 'Sports day', 'starts_on' => '2026-10-23', 'ends_on' => '2026-10-23', 'audience' => 'parents']);
            Event::query()->create(['title' => 'Staff meeting', 'starts_on' => '2026-10-22', 'ends_on' => '2026-10-22', 'audience' => 'staff']);
            Event::query()->create(['title' => 'Prize giving', 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-20', 'audience' => 'everyone']);
        });
    }

    public function test_a_parent_sees_only_their_own_children(): void
    {
        $this->actingAs($this->mother)->fromApp();
        $page = $this->getJson('/api/v1/portal')->assertOk()->json();
        $this->assertSame([['Amina Otieno', 'Grade 1 A'], ['Zawadi Otieno', 'Grade 1 A']],
            array_map(fn (array $c): array => [$c['name'], $c['place']], $page['children']));
        // Page cards: events for parents in the next two weeks (not staff events, not next month).
        $this->assertSame([['key' => 'calendar.home', 'title' => 'calendar.portal.title',
            'lines' => [['label' => 'calendar.portal.event', 'value' => '23/10/2026 · Sports day']]]], $page['cards']);

        $this->getJson('/api/v1/portal/children/'.$this->children['Amina']->ulid)->assertOk()
            ->assertJsonPath('cards.0.key', 'attendance.child');
        $this->getJson('/api/v1/portal/children/'.$this->children['Brian']->ulid)->assertNotFound();
    }

    public function test_a_card_that_fails_does_not_take_the_page_down(): void
    {
        app(PortalCards::class)->register('test.broken', 'portal', BrokenCard::class);
        $this->actingAs($this->father)->fromApp();
        $cards = $this->getJson('/api/v1/portal/children/'.$this->children['Brian']->ulid)->assertOk()->json('cards');
        $this->assertNotContains('test.broken', array_column($cards, 'key'));
        $this->assertContains('attendance.child', array_column($cards, 'key'));
    }

    public function test_cards_of_switched_off_modules_and_people_without_the_right(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->actingAs($this->father)->fromApp();
        $keys = array_column($this->getJson('/api/v1/portal/children/'.$this->children['Brian']->ulid)->json('cards'), 'key');
        $this->assertNotContains('fees.child', $keys);

        $student = $this->withRole($this->school, DefaultRoles::STUDENT);
        $this->switchTo($student)->fromApp();
        $this->getJson('/api/v1/portal')->assertForbidden();

        app(Features::class)->set(SwitchScope::School, $this->school->id, 'portal', false);
        $this->switchTo($this->father)->fromApp();
        $this->getJson('/api/v1/portal')->assertForbidden();
    }
}

final class BrokenCard implements PortalCard
{
    public function order(): int
    {
        return 1;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        throw new RuntimeException('Broken on purpose.');
    }
}
