<?php

declare(strict_types=1);

namespace Modules\Timetable\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\Section;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

final class GeneratorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    /** @var array<string, string> */
    private array $subjects = [];

    /** @var array<string, string> class name => class id */
    private array $classes = [];

    /** @var array<string, string> section label => id */
    private array $sections = [];

    /** @var array<string, User> */
    private array $teachers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool([
            'code' => 'HS', 'week_start' => 1, 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id'),
        ]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();

        foreach (['Mathematics' => 'MATH', 'English' => 'ENG', 'Science' => 'SCI', 'French' => 'FR', 'Arabic' => 'AR'] as $name => $code) {
            $this->subjects[$name] = (string) $this->postJson('/api/v1/academic/subjects', ['name' => $name, 'code' => $code])->json('id');
        }

        // 5 days × 6 lesson periods (a break after P3), so 30 lesson slots a week.
        $bell = $this->postJson('/api/v1/timetable/bells', ['name' => 'Normal day', 'weekdays' => [1, 2, 3, 4, 5]])->json('id');
        foreach ([['P1', '08:00', '08:40'], ['P2', '08:40', '09:20'], ['P3', '09:20', '10:00'], ['Break', '10:00', '10:20'], ['P4', '10:20', '11:00'], ['P5', '11:00', '11:40'], ['P6', '11:40', '12:20']] as [$n, $a, $z]) {
            $this->postJson("/api/v1/timetable/bells/$bell/periods", ['name' => $n, 'starts_at' => $a, 'ends_at' => $z, 'is_break' => $n === 'Break'])->assertCreated();
        }

        foreach (['maths', 'english', 'science', 'french', 'arabic'] as $who) {
            $this->teachers[$who] = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => ucfirst($who).' teacher']));
        }

        foreach (['Grade 1', 'Grade 2'] as $class) {
            $c = $this->postJson('/api/v1/academic/classes', ['name' => $class, 'level' => 'primary'])->json();
            $this->classes[$class] = (string) $c['id'];
            $this->sections[$class.' A'] = (string) $c['sections'][0]['id'];
            $this->putJson("/api/v1/academic/classes/{$c['id']}/subjects", ['subjects' => [
                ['subject' => $this->subjects['Mathematics'], 'is_elective' => false, 'periods_per_week' => 6],
                ['subject' => $this->subjects['English'], 'is_elective' => false, 'periods_per_week' => 5],
                ['subject' => $this->subjects['Science'], 'is_elective' => false, 'periods_per_week' => 4],
                ['subject' => $this->subjects['French'], 'is_elective' => true, 'periods_per_week' => 2],
                ['subject' => $this->subjects['Arabic'], 'is_elective' => true, 'periods_per_week' => 2],
            ]])->assertOk();

            foreach (['Mathematics' => 'maths', 'English' => 'english', 'Science' => 'science', 'French' => 'french', 'Arabic' => 'arabic'] as $subject => $who) {
                $this->assign($who, $class.' A', $subject);
            }
        }
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    private function assign(string $who, string $section, string $subject): void
    {
        $url = '/api/v1/academic/teachers/'.$this->membership($this->teachers[$who]).'/assignments';
        $current = array_map(fn (array $a): array => ['section' => $a['section']['id'], 'subject' => $a['subject']['id'] ?? null], $this->getJson($url)->json('assignments'));
        $this->putJson($url, ['assignments' => [...$current, ['section' => $this->sections[$section], 'subject' => $this->subjects[$subject]]]])->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function generate(array $extra = []): array
    {
        return $this->postJson('/api/v1/timetable/generate', $extra + ['keep_existing' => false, 'apply' => true, 'seed' => 42])->assertOk()->json();
    }

    public function test_it_builds_a_full_week_that_keeps_every_rule(): void
    {
        $this->putJson('/api/v1/timetable/rules/classes/'.$this->classes['Grade 1'], ['doubles' => [['subject' => $this->subjects['Science'], 'doubles' => 1]]])->assertOk();
        $this->putJson('/api/v1/timetable/rules/settings', ['teacher_max_per_day' => 4, 'teacher_max_per_week' => 20])->assertOk();
        $wed = $this->inSchool($this->school, fn () => Period::query()->where('name', 'P1')->value('ulid'));
        $this->putJson('/api/v1/timetable/rules/teachers/'.$this->membership($this->teachers['maths']), ['unavailable' => [['weekday' => 3, 'period' => null], ['weekday' => 1, 'period' => $wed]]])->assertOk();

        $result = $this->generate();
        // Per section: 6 + 5 + 4 single lessons, plus 2 elective slots × 2 electives side by side = 19 rows; two sections.
        $this->assertSame([], $result['missing']);
        $this->assertSame(38, $result['placed']);
        $this->assertSame(0, $result['no_teacher']);

        $this->inSchool($this->school, function (): void {
            $entries = TimetableEntry::query()->with(['period', 'subject', 'section'])->get();
            $maths = (int) Membership::query()->where('user_id', $this->teachers['maths']->id)->value('id');

            // No teacher in two places at once.
            $teacherSlots = $entries->whereNotNull('teacher_id')->map(fn (TimetableEntry $e): string => $e->teacher_id.'|'.$e->weekday.'|'.$e->period_id);
            $this->assertSame($teacherSlots->count(), $teacherSlots->unique()->count());

            // A section has one lesson at a time, except electives side by side.
            foreach ($entries->groupBy(fn (TimetableEntry $e): string => $e->section_id.'|'.$e->weekday.'|'.$e->period_id) as $same) {
                if ($same->count() > 1) {
                    $this->assertEqualsCanonicalizing(['French', 'Arabic'], $same->map(fn (TimetableEntry $e): string => (string) $e->subject?->name)->all());
                }
            }

            // The maths teacher: never on Wednesday, never Monday P1, at most 4 a day.
            $mine = $entries->where('teacher_id', $maths);
            $this->assertSame(0, $mine->where('weekday', 3)->count());
            $this->assertSame(0, $mine->filter(fn (TimetableEntry $e): bool => $e->weekday === 1 && $e->period?->name === 'P1')->count());
            $this->assertLessThanOrEqual(4, $mine->countBy('weekday')->max());

            // Spread: maths (6 lessons over 4 days for this teacher) at most twice a day; English at most once a day.
            foreach ($entries->groupBy('section_id') as $rows) {
                $this->assertLessThanOrEqual(2, $rows->where('subject.name', 'Mathematics')->countBy('weekday')->max());
                $this->assertSame(1, $rows->where('subject.name', 'English')->countBy('weekday')->max());
            }

            // Grade 1 science: one double, in two periods next to each other with no break between.
            $grade1 = (int) Section::query()->whereHas('schoolClass', fn ($q) => $q->where('name', 'Grade 1'))->value('id');
            $science = $entries->where('section_id', $grade1)->where('subject.name', 'Science')->groupBy('weekday');
            $doubleDay = $science->first(fn ($rows): bool => $rows->count() === 2);
            $this->assertNotNull($doubleDay);
            $names = $doubleDay->map(fn (TimetableEntry $e): string => (string) $e->period?->name)->sort()->values()->all();
            $this->assertContains($names, [['P1', 'P2'], ['P2', 'P3'], ['P4', 'P5'], ['P5', 'P6']]);
        });
    }

    public function test_the_same_seed_gives_the_same_result_and_a_preview_saves_nothing(): void
    {
        $preview = $this->generate(['apply' => false, 'seed' => 7]);
        $this->assertFalse($preview['applied']);
        $this->assertSame(0, $this->inSchool($this->school, fn () => TimetableEntry::query()->count()));

        $this->generate(['seed' => 7]);
        $first = $this->inSchool($this->school, fn () => TimetableEntry::query()->orderBy('section_id')->orderBy('weekday')->orderBy('period_id')->orderBy('subject_id')
            ->get(['section_id', 'weekday', 'period_id', 'subject_id', 'teacher_id'])->toArray());
        $this->generate(['seed' => 7]);
        $second = $this->inSchool($this->school, fn () => TimetableEntry::query()->orderBy('section_id')->orderBy('weekday')->orderBy('period_id')->orderBy('subject_id')
            ->get(['section_id', 'weekday', 'period_id', 'subject_id', 'teacher_id'])->toArray());
        $this->assertSame($first, $second);
        $this->assertSame(1 + 1, $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'timetable.generated')->count()), 'One log row per run.');
    }

    public function test_kept_lessons_stay_and_other_sections_are_respected(): void
    {
        // A lesson placed by hand in Grade 1 A, and a lesson of Grade 2 A that blocks the maths teacher.
        $p1 = $this->inSchool($this->school, fn () => Period::query()->where('name', 'P1')->value('ulid'));
        $this->postJson('/api/v1/timetable/entries', ['section' => $this->sections['Grade 1 A'], 'weekday' => 2, 'period' => $p1, 'subject' => $this->subjects['English'], 'teacher' => $this->membership($this->teachers['english'])])->assertCreated();
        $this->postJson('/api/v1/timetable/entries', ['section' => $this->sections['Grade 2 A'], 'weekday' => 1, 'period' => $p1, 'subject' => $this->subjects['Mathematics'], 'teacher' => $this->membership($this->teachers['maths'])])->assertCreated();

        $result = $this->generate(['sections' => [$this->sections['Grade 1 A']], 'keep_existing' => true]);
        $this->assertSame([], $result['missing']);
        $this->assertSame(18, $result['placed'], 'One English lesson was already there.');

        $this->inSchool($this->school, function (): void {
            $this->assertSame(1, TimetableEntry::query()->whereHas('section.schoolClass', fn ($q) => $q->where('name', 'Grade 2'))->count(), 'Other sections are not touched.');
            $clash = TimetableEntry::query()->whereNotNull('teacher_id')->get()
                ->groupBy(fn (TimetableEntry $e): string => $e->teacher_id.'|'.$e->weekday.'|'.$e->period_id)->filter(fn ($g): bool => $g->count() > 1);
            $this->assertCount(0, $clash);
        });
    }

    public function test_it_says_what_does_not_fit_and_why(): void
    {
        // The maths teacher may teach only 2 lessons a week: most maths lessons cannot be placed.
        $this->putJson('/api/v1/timetable/rules/settings', ['teacher_max_per_day' => 2, 'teacher_max_per_week' => 2])->assertOk();
        $result = $this->generate(['apply' => false]);

        // 2 classes × 6 maths lessons, only 2 allowed: 10 do not fit, with the reason.
        $maths = collect($result['missing'])->where('subject', 'Mathematics');
        $this->assertSame(10, $maths->sum('count'));
        $this->assertStringContainsString('most lessons', (string) $maths->first()['reason']);
    }

    public function test_rules_are_checked_and_the_generator_is_pro_only(): void
    {
        $this->putJson('/api/v1/timetable/rules/classes/'.$this->classes['Grade 1'], ['doubles' => [['subject' => $this->subjects['Science'], 'doubles' => 3]]])
            ->assertStatus(422)->assertJsonValidationErrors('doubles.0.doubles');
        $this->putJson('/api/v1/timetable/rules/settings', ['teacher_max_per_day' => 0, 'teacher_max_per_week' => 5])->assertStatus(422);

        // A lesson placed by hand at a time the teacher cannot teach: saved, with a warning.
        $this->putJson('/api/v1/timetable/rules/teachers/'.$this->membership($this->teachers['english']), ['unavailable' => [['weekday' => 4, 'period' => null]]])->assertOk();
        $p1 = $this->inSchool($this->school, fn () => Period::query()->where('name', 'P1')->value('ulid'));
        $this->postJson('/api/v1/timetable/entries', ['section' => $this->sections['Grade 1 A'], 'weekday' => 4, 'period' => $p1, 'subject' => $this->subjects['English'], 'teacher' => $this->membership($this->teachers['english'])])
            ->assertCreated()->assertJsonCount(1, 'warnings');

        $teacher = $this->teachers['english'];
        $this->switchTo($teacher)->fromApp()->postJson('/api/v1/timetable/generate', ['keep_existing' => true, 'apply' => false])->assertForbidden();

        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'basic')->value('id')])->save();
        $this->switchTo($this->owner)->fromApp()->postJson('/api/v1/timetable/generate', ['keep_existing' => true, 'apply' => false])->assertForbidden();
        $this->getJson('/api/v1/timetable/bells')->assertOk();
    }
}
