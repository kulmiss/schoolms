<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\School;
use App\Platform\SchoolDataPurge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * The full delete on real demo data is checked in DemoSeederTest (it seeds once, which is slow).
 */
final class SchoolDataPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_open_school_is_never_deleted(): void
    {
        $school = $this->makeSchool(['status' => School::STATUS_SUSPENDED]);

        $this->expectException(LogicException::class);
        app(SchoolDataPurge::class)->run($school);
    }

    public function test_children_are_deleted_before_their_parents(): void
    {
        $order = app(SchoolDataPurge::class)->tenantTables();

        // membership_roles points at memberships, which points at nothing deleted before it.
        $this->assertLessThan(array_search('memberships', $order, true), array_search('membership_roles', $order, true));
        $this->assertLessThan(array_search('roles', $order, true), array_search('membership_roles', $order, true));
        $this->assertNotContains('platform_invoices', $order);
        $this->assertNotContains('schools', $order);
    }
}
