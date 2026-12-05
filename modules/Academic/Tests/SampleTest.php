<?php

declare(strict_types=1);

namespace Modules\Academic\Tests;

use App\Access\DefaultRoles;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Subject;
use Modules\Academic\SampleData;
use Tests\TestCase;

final class SampleTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['code' => 'HS']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    public function test_sample_classes_follow_the_levels_and_go_away_in_one_click(): void
    {
        $this->postJson('/api/v1/academic/sample')->assertStatus(422);

        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['school.levels' => ['primary', 'secondary']]));
        $this->postJson('/api/v1/academic/sample')->assertCreated()->assertJsonPath('classes', 12);

        $classes = $this->getJson('/api/v1/academic/classes')->json('data');
        $this->assertSame('Grade 1', $classes[0]['name']);
        $this->assertSame('A', $classes[0]['sections'][0]['name']);
        $grade7 = collect($classes)->firstWhere('name', 'Grade 7');
        $this->assertTrue(collect($grade7['subjects'])->firstWhere('name', 'French')['is_elective']);
        $this->assertSame(6, collect($classes[0]['subjects'])->firstWhere('name', 'Mathematics')['periods_per_week']);
        // Shared subjects are added once (Mathematics is in both levels).
        $this->assertSame(1, $this->inSchool($this->school, fn () => Subject::query()->where('code', 'MATH')->count()));

        // Only for an empty school.
        $this->postJson('/api/v1/academic/sample')->assertStatus(409);

        // A class the school added itself stays when the samples are removed.
        $this->postJson('/api/v1/academic/classes', ['name' => 'Remedial', 'level' => 'primary'])->assertCreated();
        $this->deleteJson('/api/v1/academic/sample')->assertOk()->assertJsonPath('classes', 12);
        $this->assertSame(['Remedial'], array_column($this->getJson('/api/v1/academic/classes')->json('data'), 'name'));
        $this->assertSame(0, $this->inSchool($this->school, fn () => SchoolClass::query()->withTrashed()->where('is_sample', true)->count()));
    }

    public function test_samples_in_use_are_real_data_and_stay(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['school.levels' => ['kg']]));
        $this->postJson('/api/v1/academic/sample')->assertCreated();
        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $section = $this->getJson('/api/v1/academic/classes')->json('data.0.sections.0.id');
        $this->postJson('/api/v1/students', ['first_name' => 'A', 'last_name' => 'B', 'admitted_on' => '2026-09-01', 'section' => $section])->assertCreated();

        $this->deleteJson('/api/v1/academic/sample')->assertStatus(409);
        $this->assertSame(3, count($this->getJson('/api/v1/academic/classes')->json('data')));

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->deleteJson('/api/v1/academic/sample')->assertForbidden();
    }

    public function test_one_subject_code_always_has_the_same_name(): void
    {
        // Subjects are shared between levels by code, so a code must never mean two subjects.
        $names = [];

        foreach (SampleData::levels() as $level => $plan) {
            foreach ($plan['subjects'] as [$name, $code]) {
                $this->assertSame($names[$code] ?? $name, $name, "Code $code in $level");
                $names[$code] = $name;
            }
        }
    }
}
