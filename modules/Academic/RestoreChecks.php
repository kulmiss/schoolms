<?php

declare(strict_types=1);

namespace Modules\Academic;

use Illuminate\Database\Eloquent\Model;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;

/**
 * Things that must still be true when something comes back from the recycle bin.
 * Each check answers 409 with a plain message when restoring would clash.
 */
final class RestoreChecks
{
    public function year(Model $year): void
    {
        if ($year instanceof AcademicYear && Overlaps::year($year->starts_on->toDateString(), $year->ends_on->toDateString(), $year->id)) {
            abort(409, __('Another year already covers these dates.'));
        }
    }

    public function schoolClass(Model $class): void
    {
        if ($class instanceof SchoolClass && Names::classTaken($class->name, $class->id)) {
            abort(409, __('Another class already has this name.'));
        }
    }

    public function section(Model $section): void
    {
        if (! $section instanceof Section) {
            return;
        }

        if (! SchoolClass::query()->whereKey($section->class_id)->exists()) {
            abort(409, __('Restore its class first.'));
        }

        if (Names::sectionTaken($section->class_id, $section->branch_id, $section->name, $section->id)) {
            abort(409, __('This class already has a section with this name.'));
        }
    }

    public function subject(Model $subject): void
    {
        if ($subject instanceof Subject && Names::subjectCodeTaken($subject->code, $subject->id)) {
            abort(409, __('Another subject already has this code.'));
        }
    }
}
