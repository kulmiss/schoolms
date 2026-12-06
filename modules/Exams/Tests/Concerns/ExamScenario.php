<?php

declare(strict_types=1);

namespace Modules\Exams\Tests\Concerns;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Modules\Exams\Models\Exam;

/**
 * Shared by the marks and publishing tests: the same small school every time.
 * Maths teacher: Maths in section A. CAT 1 (30%, Maths out of 50) and End of term (70%), both open.
 */
trait ExamScenario
{
    private School $school;

    private User $owner;

    private User $mathsTeacher;

    private User $otherTeacher;

    private string $term;

    private string $year;

    private string $classId;

    private string $type;

    private string $sectionA;

    private string $sectionB;

    /** @var array<string, string> code => id */
    private array $subjects = [];

    /** @var array<string, string> name => id */
    private array $students = [];

    /** @var array<string, array<string, mixed>> exam name => detail */
    private array $exams = [];

    /** A school with Grade 1 A and B, three subjects (French elective), four students and two open exams. */
    protected function makeScenario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->mathsTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->otherTeacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($this->owner)->fromApp();

        $year = $this->year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated()->json('id');
        $this->term = (string) $this->postJson("/api/v1/academic/years/$year/terms", ['name' => 'Term 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-18'])->assertCreated()->json('id');
        foreach (['MAT' => 'Mathematics', 'ENG' => 'English', 'FRE' => 'French'] as $code => $name) {
            $this->subjects[$code] = (string) $this->postJson('/api/v1/academic/subjects', ['name' => $name, 'code' => $code])->assertCreated()->json('id');
        }
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->classId = (string) $class['id'];
        $this->sectionA = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->sectionA", ['name' => 'A'])->assertOk();
        $this->sectionB = (string) $this->postJson("/api/v1/academic/classes/{$class['id']}/sections", ['name' => 'B'])->assertCreated()->json('id');
        $this->putJson("/api/v1/academic/classes/{$class['id']}/subjects", ['subjects' => [
            ['subject' => $this->subjects['MAT'], 'is_elective' => false],
            ['subject' => $this->subjects['ENG'], 'is_elective' => false],
            ['subject' => $this->subjects['FRE'], 'is_elective' => true],
        ]])->assertOk();

        foreach (['Amina' => $this->sectionA, 'Brian' => $this->sectionA, 'Chebet' => $this->sectionA, 'Dawit' => $this->sectionB] as $name => $section) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02',
                'admitted_on' => '2026-09-01', 'section' => $section,
            ])->assertCreated()->json('id');
        }
        // Only Amina takes French.
        $this->putJson("/api/v1/students/{$this->students['Amina']}/subjects", ['subjects' => [$this->subjects['FRE']]])->assertOk();

        // The maths teacher teaches Maths in section A only.
        $this->putJson('/api/v1/academic/teachers/'.$this->membership($this->mathsTeacher).'/assignments', ['assignments' => [
            ['section' => $this->sectionA, 'subject' => $this->subjects['MAT']],
        ]])->assertOk();

        $type = $this->type = (string) $this->postJson('/api/v1/exams/types', ['name' => 'CAT', 'code' => 'CAT'])->assertCreated()->json('id');
        foreach (['CAT 1' => 30, 'End of term' => 70] as $name => $weight) {
            $exam = $this->postJson('/api/v1/exams', ['term' => $this->term, 'type' => $type, 'name' => $name, 'weight' => $weight, 'classes' => [$class['id']]])
                ->assertCreated()->json();
            $this->exams[$name] = $this->patchJson("/api/v1/exams/{$exam['id']}", ['status' => 'open'])->assertOk()->json();
        }

        // CAT 1 Maths is out of 50.
        $this->patchJson("/api/v1/exams/{$this->exams['CAT 1']['id']}/subjects/{$this->sheetId('CAT 1', 'Mathematics')}", ['max_marks' => 50])->assertOk();
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    private function sheetId(string $exam, string $subject): string
    {
        return (string) collect($this->exams[$exam]['groups'][0]['subjects'])->firstWhere('subject.name', $subject)['id'];
    }

    private function sheet(string $exam, string $subject, ?string $section = null): TestResponse
    {
        return $this->getJson('/api/v1/exams/marks?'.http_build_query(['sheet' => $this->sheetId($exam, $subject), 'section' => $section ?? $this->sectionA]));
    }

    /**
     * @param  array<string, array<string, mixed>>  $marks  first name => mark
     * @param  array<string, mixed>  $extra
     */
    private function save(string $exam, string $subject, array $marks, array $extra = [], ?string $section = null): TestResponse
    {
        return $this->putJson('/api/v1/exams/marks', $extra + [
            'sheet' => $this->sheetId($exam, $subject), 'section' => $section ?? $this->sectionA,
            'marks' => array_map(fn (string $name, array $m): array => ['student' => $this->students[$name] ?? $name] + $m + ['state' => 'scored'],
                array_keys($marks), array_values($marks)),
        ]);
    }

    private function setStatus(string $exam, string $status): void
    {
        $this->inSchool($this->school, fn () => Exam::query()->where('ulid', $this->exams[$exam]['id'])->update(['status' => $status]));
    }
}
