<?php

declare(strict_types=1);

namespace Modules\Exams\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Exams\Models\ExamSubject;
use Modules\Exams\Models\GradingScale;
use Tests\TestCase;

final class ExamsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private string $year;

    /** @var array<string, string> term name => id */
    private array $terms = [];

    /** @var array<string, string> class name => id */
    private array $classes = [];

    /** @var array<string, string> subject code => id */
    private array $subjects = [];

    private string $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool();
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated()->json('id');
        foreach (['Term 1' => ['2026-09-01', '2026-12-18'], 'Term 2' => ['2027-01-05', '2027-04-02'], 'Term 3' => ['2027-04-20', '2027-07-31']] as $name => [$from, $to]) {
            $this->terms[$name] = (string) $this->postJson("/api/v1/academic/years/$this->year/terms", ['name' => $name, 'starts_on' => $from, 'ends_on' => $to])->assertCreated()->json('id');
        }

        foreach (['MAT' => 'Mathematics', 'ENG' => 'English', 'FRE' => 'French', 'ART' => 'Art'] as $code => $name) {
            $this->subjects[$code] = (string) $this->postJson('/api/v1/academic/subjects', ['name' => $name, 'code' => $code])->assertCreated()->json('id');
        }

        foreach (['KG 1' => 'kg', 'Grade 1' => 'primary', 'Grade 2' => 'primary'] as $name => $level) {
            $this->classes[$name] = (string) $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => $level])->assertCreated()->json('id');
        }

        // Grade 1: Maths, English and French (elective). Grade 2: Maths and English. KG 1: Art.
        $this->classSubjects('Grade 1', ['MAT' => false, 'ENG' => false, 'FRE' => true]);
        $this->classSubjects('Grade 2', ['MAT' => false, 'ENG' => false]);
        $this->classSubjects('KG 1', ['ART' => false]);

        $this->cat = (string) $this->postJson('/api/v1/exams/types', ['name' => 'CAT', 'code' => 'cat'])->assertCreated()->assertJsonPath('code', 'CAT')->json('id');
    }

    /**
     * @param  array<string, bool>  $subjects  code => elective
     */
    private function classSubjects(string $class, array $subjects): void
    {
        $this->putJson("/api/v1/academic/classes/{$this->classes[$class]}/subjects", ['subjects' => array_map(
            fn (string $code, bool $elective): array => ['subject' => $this->subjects[$code], 'is_elective' => $elective],
            array_keys($subjects), array_values($subjects),
        )])->assertOk();
    }

    /**
     * @param  list<string>  $classes
     * @param  array<string, mixed>  $extra
     */
    private function exam(string $name, float $weight, array $classes, string $term = 'Term 1', array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/exams', $extra + [
            'term' => $this->terms[$term], 'type' => $this->cat, 'name' => $name, 'weight' => $weight,
            'classes' => array_map(fn (string $c): string => $this->classes[$c], $classes),
        ]);
    }

    public function test_the_built_in_scales_exist_once_and_kg_uses_words(): void
    {
        $setup = $this->getJson('/api/v1/exams/setup')->assertOk();
        $this->getJson('/api/v1/exams/setup')->assertOk();

        $this->assertSame(['Standard (A–E)', 'Words (KG)'], array_column($setup->json('scales'), 'name'));
        $this->assertSame(['A', 'B', 'C', 'D', 'E'], array_column($setup->json('scales.0.bands'), 'label'));
        // (JSON has no 80.0: whole numbers come back as 80.)
        $this->assertSame([80, 70, 60, 50, 0], array_column($setup->json('scales.0.bands'), 'min_percent'));
        $this->assertSame([true, true, true, true, false], array_column($setup->json('scales.0.bands'), 'is_pass'));
        $this->assertSame([null, null, null, null, null], array_column($setup->json('scales.1.bands'), 'min_percent'));
        $this->inSchool($this->school, fn () => $this->assertSame(2, GradingScale::query()->count()));

        [$standard, $words] = array_column($setup->json('scales'), 'id');
        $byClass = array_column($setup->json('classes'), 'scale', 'name');
        $this->assertSame(['Grade 1' => $standard, 'Grade 2' => $standard, 'KG 1' => $words], $byClass);
        $setup->assertJsonPath('settings', ['pass_mark' => 50, 'max_failed_subjects' => null, 'show_rank' => true, 'parents_see_rank' => false,
            'report_template' => 'classic', 'paper' => 'A4', 'must_pass' => []]);
    }

    public function test_a_school_makes_its_own_scales_and_gives_them_to_classes(): void
    {
        $bands = [
            ['label' => 'Distinction', 'min_percent' => 75, 'points' => 1],
            ['label' => 'Credit', 'min_percent' => 60, 'points' => 2],
            ['label' => 'Pass', 'min_percent' => 40.5, 'points' => 3],
            ['label' => 'Fail', 'min_percent' => 0, 'points' => 4, 'is_pass' => false],
        ];
        $scale = $this->postJson('/api/v1/exams/scales', ['name' => 'Secondary', 'kind' => 'marks', 'bands' => $bands])->assertCreated()
            ->assertJsonPath('bands.2.min_percent', 40.5)->assertJsonPath('bands.3.is_pass', false)->json('id');

        // Wrong lists are refused, and nothing is half-saved.
        $bad = fn (array $b, string $kind = 'marks') => $this->postJson('/api/v1/exams/scales', ['name' => 'Bad', 'kind' => $kind, 'bands' => $b]);
        $bad([['label' => 'A', 'min_percent' => 50], ['label' => 'B', 'min_percent' => 10]])->assertJsonPath('errors.bands.0', 'One grade must start at 0%, so every mark gets a grade.');
        $bad([['label' => 'A', 'min_percent' => 0], ['label' => 'B', 'min_percent' => 0]])->assertJsonPath('errors.bands.0', 'Two grades start at the same %.');
        $bad([['label' => 'A', 'min_percent' => 50], ['label' => 'a', 'min_percent' => 0]])->assertJsonPath('errors.bands.0', 'Each grade needs its own name.');
        $bad([['label' => 'A', 'min_percent' => 50], ['label' => 'B']])->assertJsonPath('errors.bands.0', 'Each grade needs a lowest % from 0 to 100.');
        $bad([['label' => 'A', 'min_percent' => 50, 'is_pass' => false], ['label' => 'B', 'min_percent' => 0, 'is_pass' => false]])->assertJsonPath('errors.bands.0', 'At least one grade must be a pass.');
        $bad([['label' => 'A', 'min_percent' => 0]])->assertJsonValidationErrors('bands');
        $bad([['label' => 'A', 'min_percent' => 50.555], ['label' => 'B', 'min_percent' => 0]])->assertJsonValidationErrors('bands.0.min_percent');
        $this->postJson('/api/v1/exams/scales', ['name' => 'Secondary', 'kind' => 'marks', 'bands' => $bands])->assertJsonValidationErrors('name');
        $this->inSchool($this->school, fn () => $this->assertSame(0, GradingScale::query()->where('name', 'Bad')->count()));

        // Words only: no percent needed.
        $this->postJson('/api/v1/exams/scales', ['name' => 'Stars', 'kind' => 'words', 'bands' => [['label' => '3 stars'], ['label' => '2 stars'], ['label' => '1 star', 'is_pass' => false]]])
            ->assertCreated()->assertJsonPath('bands.0.min_percent', null);

        // Grade 2 uses it; then the school deletes it and Grade 2 goes back to the standard scale.
        $this->putJson('/api/v1/exams/class-scales', ['class' => $this->classes['Grade 2'], 'scale' => $scale])->assertOk();
        $this->assertSame($scale, array_column($this->getJson('/api/v1/exams/setup')->json('classes'), 'scale', 'name')['Grade 2']);
        $this->putJson("/api/v1/exams/scales/$scale", ['name' => 'Secondary 2', 'bands' => array_slice($bands, 2)])->assertOk()
            ->assertJsonPath('name', 'Secondary 2')->assertJsonCount(2, 'bands');
        $this->deleteJson("/api/v1/exams/scales/$scale")->assertOk();
        $setup = $this->getJson('/api/v1/exams/setup');
        $this->assertSame($setup->json('scales.0.id'), array_column($setup->json('classes'), 'scale', 'name')['Grade 2']);

        // Built-in scales can be changed, not deleted.
        $this->deleteJson('/api/v1/exams/scales/'.$setup->json('scales.0.id'))->assertJsonPath('errors.scale.0', 'Built-in scales cannot be deleted.');
    }

    public function test_an_exam_gets_the_subjects_of_its_classes_and_weights_add_up_per_class(): void
    {
        $exam = $this->exam('CAT 1', 15, ['Grade 1', 'Grade 2'], extra: ['starts_on' => '2026-10-05', 'ends_on' => '2026-10-09'])->assertCreated()
            ->assertJsonPath('weight', 15)->assertJsonPath('status', 'draft')->assertJsonPath('subjects_count', 5)->json();

        // Every subject of each class (electives too), out of 100.
        $this->assertSame(['Grade 1', 'Grade 2'], array_map(fn (array $g): string => $g['class']['name'], $exam['groups']));
        $this->assertSame(['English', 'French', 'Mathematics'], array_column(array_column($exam['groups'][0]['subjects'], 'subject'), 'name'));
        $this->assertSame([100, 100, 100], array_column($exam['groups'][0]['subjects'], 'max_marks'));
        $this->assertSame('marks', $exam['groups'][0]['scale']['kind']);
        $this->assertSame(['English', 'Mathematics'], array_column(array_column($exam['groups'][1]['subjects'], 'subject'), 'name'));

        $this->exam('CAT 2', 15, ['Grade 1'])->assertCreated();
        $this->exam('End of term', 70, ['Grade 1', 'Grade 2'])->assertCreated();
        $this->exam('Words check', 100, ['KG 1'], 'Term 2')->assertCreated()->assertJsonPath('groups.0.scale.kind', 'words');

        $list = $this->getJson("/api/v1/exams?term={$this->terms['Term 1']}")->assertOk();
        $this->assertSame(['CAT 1', 'CAT 2', 'End of term'], array_column($list->json('data'), 'name'));
        // Grade 1: 15 + 15 + 70 = 100%. Grade 2 is missing a CAT: 85%.
        $this->assertSame([['Grade 1', 100, 3], ['Grade 2', 85, 2]], array_map(
            fn (array $w): array => [$w['class']['name'], $w['weight'], $w['exams']], $list->json('weights')));
    }

    public function test_exam_details_are_checked(): void
    {
        $this->exam('Too heavy', 100.5, ['Grade 1'])->assertJsonValidationErrors('weight');
        $this->exam('Zero', 0, ['Grade 1'])->assertJsonValidationErrors('weight');
        $this->exam('Thin', 12.345, ['Grade 1'])->assertJsonValidationErrors('weight');
        $this->exam('None', 10, [])->assertJsonValidationErrors('classes');
        $this->postJson('/api/v1/exams', ['term' => $this->terms['Term 1'], 'type' => $this->cat, 'name' => 'X', 'weight' => 10, 'classes' => ['01aaaaaaaaaaaaaaaaaaaaaaaa']])
            ->assertJsonPath('errors.classes.0', 'Choose classes from the list.');
        $this->exam('Outside', 10, ['Grade 1'], extra: ['starts_on' => '2026-12-15', 'ends_on' => '2027-01-08'])
            ->assertJsonPath('errors.starts_on.0', 'The exam days must be inside the term.');
        $this->exam('Backwards', 10, ['Grade 1'], extra: ['starts_on' => '2026-10-09', 'ends_on' => '2026-10-05'])
            ->assertJsonPath('errors.ends_on.0', 'The last day cannot be before the first day.');
        $this->exam('Half', 10, ['Grade 1'], extra: ['starts_on' => '2026-10-09'])
            ->assertJsonPath('errors.ends_on.0', 'Give both the first and the last day, or neither.');

        // An archived year can be read, not changed.
        $exam = $this->exam('CAT 1', 30, ['Grade 1'])->assertCreated()->json('id');
        $next = (string) $this->postJson('/api/v1/academic/years', ['name' => '2027/2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31'])->assertCreated()->json('id');
        $this->postJson("/api/v1/academic/years/$next/current")->assertOk();
        $this->postJson("/api/v1/academic/years/$this->year/archive")->assertOk();
        $this->exam('CAT 2', 30, ['Grade 1'])->assertJsonPath('errors.term.0', 'This school year is archived. You can look, not change.');
        $this->patchJson("/api/v1/exams/$exam", ['name' => 'New'])->assertJsonPath('errors.exam.0', 'This school year is archived. You can look, not change.');
        $this->getJson("/api/v1/exams/$exam")->assertOk()->assertJsonPath('name', 'CAT 1');
    }

    public function test_the_office_changes_classes_subjects_and_maximum_marks(): void
    {
        $exam = $this->exam('CAT 1', 20, ['Grade 1'])->assertCreated()->json();
        $id = $exam['id'];
        $maths = collect($exam['groups'][0]['subjects'])->firstWhere('subject.name', 'Mathematics');
        $french = collect($exam['groups'][0]['subjects'])->firstWhere('subject.name', 'French');

        $this->patchJson("/api/v1/exams/$id/subjects/{$maths['id']}", ['max_marks' => 50])->assertOk()->assertJsonPath('groups.0.subjects.2.max_marks', 50);
        $this->patchJson("/api/v1/exams/$id/subjects/{$maths['id']}", ['max_marks' => 0])->assertJsonValidationErrors('max_marks');
        $this->deleteJson("/api/v1/exams/$id/subjects/{$french['id']}")->assertOk()->assertJsonCount(2, 'groups.0.subjects');
        $this->postJson("/api/v1/exams/$id/subjects", ['class' => $this->classes['Grade 1'], 'subject' => $this->subjects['FRE'], 'max_marks' => 40])
            ->assertCreated()->assertJsonCount(3, 'groups.0.subjects')->assertJsonPath('groups.0.subjects.1.max_marks', 40);
        $this->postJson("/api/v1/exams/$id/subjects", ['class' => $this->classes['Grade 1'], 'subject' => $this->subjects['ART']])
            ->assertJsonPath('errors.subject.0', 'This class does not have this subject.');
        $this->postJson("/api/v1/exams/$id/subjects", ['class' => $this->classes['Grade 2'], 'subject' => $this->subjects['MAT']])
            ->assertJsonPath('errors.class.0', 'This class does not sit this exam.');

        // Grade 2 joins, Grade 1 leaves (with its subjects); the name, weight and status change.
        $this->patchJson("/api/v1/exams/$id", ['classes' => [$this->classes['Grade 2']], 'name' => 'CAT one', 'weight' => 25.5, 'status' => 'open'])->assertOk()
            ->assertJsonPath('name', 'CAT one')->assertJsonPath('weight', 25.5)->assertJsonPath('status', 'open')
            ->assertJsonPath('groups.0.class.name', 'Grade 2')->assertJsonCount(1, 'groups')->assertJsonPath('subjects_count', 2);
        $this->patchJson("/api/v1/exams/$id", ['status' => 'published'])->assertJsonValidationErrors('status');
        $this->patchJson("/api/v1/exams/$id", ['term' => $this->terms['Term 2']])->assertJsonValidationErrors('term');

        // A subject of another exam cannot be changed through this one.
        $other = $this->exam('CAT 2', 20, ['Grade 1'])->json('groups.0.subjects.0.id');
        $this->patchJson("/api/v1/exams/$id/subjects/$other", ['max_marks' => 10])->assertNotFound();

        // Delete: to the recycle bin; its type cannot be deleted while exams use it.
        $this->deleteJson("/api/v1/exams/$id")->assertOk();
        $this->getJson("/api/v1/exams/$id")->assertNotFound();
        $this->deleteJson("/api/v1/exams/types/$this->cat")->assertJsonPath('errors.type.0', 'Exams use this type. It cannot be deleted.');
        $this->getJson('/api/v1/recycle-bin')->assertOk()->assertJsonFragment(['count' => 1, 'key' => 'exam', 'label' => 'Exams']);
    }

    public function test_terms_count_equally_unless_the_school_sets_weights(): void
    {
        $weights = fn () => array_column($this->getJson('/api/v1/exams/setup')->json('years.0.terms'), 'weight');
        // 33.33 + 33.33 + 33.34 = 100.
        $this->assertSame([33.33, 33.33, 33.34], $weights());

        $set = fn (?array $w) => $this->putJson("/api/v1/exams/years/$this->year/term-weights", ['weights' => $w === null ? null : array_map(
            fn (string $term, float $weight): array => ['term' => $this->terms[$term], 'weight' => $weight], array_keys($w), array_values($w))]);
        $set(['Term 1' => 30, 'Term 2' => 30, 'Term 3' => 40])->assertOk();
        $this->assertSame([30, 30, 40], $weights());

        $set(['Term 1' => 30, 'Term 2' => 30, 'Term 3' => 30])->assertJsonPath('errors.weights.0', 'The terms must add up to 100%.');
        $set(['Term 1' => 50, 'Term 2' => 50])->assertJsonPath('errors.weights.0', 'Give a weight for every term of the year.');
        $set(null)->assertOk();
        $this->assertSame([33.33, 33.33, 33.34], $weights());
    }

    public function test_pass_rules_are_saved(): void
    {
        $this->putJson('/api/v1/exams/settings', ['pass_mark' => 45.5, 'max_failed_subjects' => 2, 'show_rank' => false])->assertOk()
            ->assertExactJson(['pass_mark' => 45.5, 'max_failed_subjects' => 2, 'show_rank' => false, 'parents_see_rank' => false, 'report_template' => 'classic', 'paper' => 'A4', 'must_pass' => []]);
        $this->putJson('/api/v1/exams/settings', ['max_failed_subjects' => null])->assertOk()->assertJsonPath('max_failed_subjects', null);
        $this->putJson('/api/v1/exams/settings', ['pass_mark' => 101])->assertJsonValidationErrors('pass_mark');
        $this->putJson('/api/v1/exams/settings', ['max_failed_subjects' => -1])->assertJsonValidationErrors('max_failed_subjects');
    }

    public function test_rights_come_from_the_role(): void
    {
        $exam = $this->exam('CAT 1', 20, ['Grade 1'])->json('id');
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp();
        $this->getJson('/api/v1/exams/setup')->assertOk();
        $this->getJson("/api/v1/exams?term={$this->terms['Term 1']}")->assertOk();
        $this->getJson("/api/v1/exams/$exam")->assertOk();
        $this->exam('CAT 2', 20, ['Grade 1'])->assertForbidden();
        $this->patchJson("/api/v1/exams/$exam", ['name' => 'X'])->assertForbidden();
        $this->putJson('/api/v1/exams/settings', ['show_rank' => false])->assertForbidden();
        $this->postJson('/api/v1/exams/types', ['name' => 'Quiz', 'code' => 'Q'])->assertForbidden();

        $this->switchTo($this->withRole($this->school, DefaultRoles::PARENT))->fromApp();
        $this->getJson('/api/v1/exams/setup')->assertForbidden();
    }

    public function test_other_schools_never_see_or_change_them(): void
    {
        $exam = $this->exam('CAT 1', 20, ['Grade 1'])->json();
        $scale = $this->getJson('/api/v1/exams/setup')->json('scales.0.id');

        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->getJson("/api/v1/exams/{$exam['id']}")->assertNotFound();
        $this->patchJson("/api/v1/exams/{$exam['id']}", ['name' => 'Mine'])->assertNotFound();
        $this->patchJson("/api/v1/exams/{$exam['id']}/subjects/{$exam['groups'][0]['subjects'][0]['id']}", ['max_marks' => 1])->assertNotFound();
        $this->putJson("/api/v1/exams/scales/$scale", ['bands' => [['label' => 'X', 'min_percent' => 0], ['label' => 'Y', 'min_percent' => 1]]])->assertNotFound();
        $this->deleteJson("/api/v1/exams/types/$this->cat")->assertNotFound();
        $this->getJson("/api/v1/exams?term={$this->terms['Term 1']}")->assertNotFound();
        $this->putJson("/api/v1/exams/years/$this->year/term-weights", ['weights' => null])->assertNotFound();
        // Its own setup has its own built-in scales, not ours.
        $this->assertNotContains($scale, array_column($this->getJson('/api/v1/exams/setup')->json('scales'), 'id'));
        $this->inSchool($this->school, fn () => $this->assertSame(3, ExamSubject::query()->count()));
    }

    public function test_switched_off_the_module_is_gone(): void
    {
        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'exams', false);
        $this->getJson('/api/v1/exams/setup')->assertForbidden();
    }
}
