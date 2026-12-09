<?php

declare(strict_types=1);

namespace Modules\Timetable\Tests;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Timetable\Models\TimetableEntry;
use Tests\TestCase;

/**
 * A big, tight school: 30 sections, 35 lessons each in 40 periods, 30 teachers busy 35 periods a week.
 */
final class GeneratorScaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_big_tight_school_is_almost_fully_built_without_clashes(): void
    {
        $school = $this->makeSchool(['code' => 'HS', 'week_start' => 1, 'weekend_days' => [0, 6], 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $owner = $this->withRole($school, DefaultRoles::OWNER);
        $this->actingAs($owner)->fromApp();
        $this->postJson('/api/v1/academic/years', ['name' => 'Y', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31']);
        $bell = $this->postJson('/api/v1/timetable/bells', ['name' => 'N', 'weekdays' => [1, 2, 3, 4, 5]])->json('id');
        for ($p = 0; $p < 8; $p++) {
            $this->postJson("/api/v1/timetable/bells/$bell/periods", ['name' => "P$p", 'starts_at' => sprintf('%02d:00', 7 + $p), 'ends_at' => sprintf('%02d:45', 7 + $p)]);
        }
        $subjects = [];
        foreach (['A' => 6, 'B' => 6, 'C' => 5, 'D' => 5, 'E' => 4, 'F' => 4, 'G' => 3, 'H' => 2] as $code => $n) {
            $subjects[$code] = [(string) $this->postJson('/api/v1/academic/subjects', ['name' => "Subject $code", 'code' => $code])->json('id'), $n];
        }
        $teachers = [];
        for ($t = 0; $t < 30; $t++) {
            $u = $this->withRole($school, DefaultRoles::TEACHER);
            $teachers[] = $this->inSchool($school, fn () => (string) Membership::query()->where('user_id', $u->id)->value('ulid'));
        }
        $assign = [];
        $ti = 0;
        for ($c = 0; $c < 10; $c++) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => "Grade $c", 'level' => 'primary'])->json();
            $this->putJson("/api/v1/academic/classes/{$class['id']}/subjects", ['subjects' => array_map(fn ($s) => ['subject' => $s[0], 'is_elective' => false, 'periods_per_week' => $s[1]], array_values($subjects))]);
            $sections = [$class['sections'][0]['id']];
            foreach (['B', 'C'] as $n) {
                $sections[] = $this->postJson("/api/v1/academic/classes/{$class['id']}/sections", ['name' => $n])->json('id');
            }
            foreach ($sections as $sec) {
                foreach ($subjects as [$sid, $n]) {
                    $assign[$teachers[$ti % 30]][] = ['section' => $sec, 'subject' => $sid];
                    $ti++;
                }
            }
        }
        foreach ($assign as $m => $list) {
            $this->putJson("/api/v1/academic/teachers/$m/assignments", ['assignments' => $list])->assertOk();
        }
        $this->putJson('/api/v1/timetable/rules/settings', ['teacher_max_per_day' => 8, 'teacher_max_per_week' => 40]);
        $r = $this->postJson('/api/v1/timetable/generate', ['keep_existing' => false, 'apply' => true, 'seed' => 1])->assertOk()->json();

        $this->assertSame(1050, $r['wanted']);
        // Without the repair step about 1,020 fit; with it nearly all do.
        $this->assertGreaterThanOrEqual(1045, $r['placed']);
        $this->assertSame($r['wanted'] - $r['placed'], array_sum(array_column($r['missing'], 'count')), 'Every lesson that did not fit is reported.');

        $this->inSchool($school, function (): void {
            $rows = TimetableEntry::query()->get();
            $this->assertSame($rows->count(), $rows->map(fn ($e): string => $e->teacher_id.'|'.$e->weekday.'|'.$e->period_id)->unique()->count(), 'No teacher in two places.');
            $this->assertSame($rows->count(), $rows->map(fn ($e): string => $e->section_id.'|'.$e->weekday.'|'.$e->period_id)->unique()->count(), 'No section double-booked.');
        });
    }
}
