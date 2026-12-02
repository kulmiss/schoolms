<?php

declare(strict_types=1);

namespace Tests\Unit\Schools;

use App\Models\School;
use App\Schools\SchoolDates;
use Tests\TestCase;

final class SchoolDatesTest extends TestCase
{
    public function test_days_follow_the_school_format_and_calendar(): void
    {
        $school = new School(['calendar' => 'gregorian', 'date_format' => 'DD/MM/YYYY']);
        $this->assertSame('05/10/2026', SchoolDates::day($school, '2026-10-05'));
        $school->date_format = 'MM/DD/YYYY';
        $this->assertSame('10/05/2026', SchoolDates::day($school, '2026-10-05'));
        $school->date_format = 'YYYY-MM-DD';
        $this->assertSame('2026-10-05', SchoolDates::day($school, '2026-10-05'));
        $school->date_format = 'DD.MM.YYYY';
        $this->assertSame('05.10.2026', SchoolDates::day($school, '2026-10-05'));

        // 5 October 2026 = 25 Meskerem 2019 E.C. (the same as the screens show).
        $ethiopian = new School(['calendar' => 'ethiopian', 'date_format' => 'DD/MM/YYYY']);
        $this->assertSame('25/01/2019 E.C.', SchoolDates::day($ethiopian, '2026-10-05'));
        // Pagume (month 13).
        $this->assertSame('05/13/2018 E.C.', SchoolDates::day($ethiopian, '2026-09-10'));
    }
}
