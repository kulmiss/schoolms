<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Calendar\Models\Holiday;
use Modules\Diary\Models\DiaryEntry;
use Tests\TestCase;

/**
 * The live demo is rebuilt every night for years: in a later school year it must still be a
 * complete, current demo (DemoYear).
 */
final class DemoSeederLaterYearTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_is_complete_and_current_in_a_later_school_year(): void
    {
        // Two school years after the one the demo is written for.
        $this->travelTo(CarbonImmutable::parse('2028-10-10 09:00'));
        $this->seed(DemoSeeder::class);
        $context = app(CurrentSchool::class);
        foreach (['DEMO' => '2028/2029', 'HOPE' => '2021 E.C.', 'SKILL' => '2028/2029'] as $code => $name) {
            $school = School::query()->where('code', $code)->sole();
            $context->runAs($school, function () use ($name, $code): void {
                $current = AcademicYear::query()->where('is_current', true)->sole();
                $this->assertSame($name, $current->name, $code);
                $this->assertTrue($current->starts_on->lte(today()) && $current->ends_on->gte(today()), "$code: today is in the current year");
                $this->assertSame(1, AcademicYear::query()->whereNotNull('archived_at')->count(), $code);
                $this->assertTrue(AttendanceSession::query()->where('on_date', '>=', today()->subDays(14)->toDateString())->exists(), "$code: attendance of the last days");
                $this->assertTrue(Holiday::query()->where('starts_on', '>=', today()->subYear())->exists(), "$code: this year's holidays");
            });
        }

        $context->runAs(School::query()->where('code', 'DEMO')->sole(), fn () => $this->assertGreaterThan(5, DiaryEntry::query()->count()));
    }
}
