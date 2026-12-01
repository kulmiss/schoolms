<?php

declare(strict_types=1);

namespace Modules\Academic\Providers;

use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Illuminate\Database\Eloquent\Model;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\RestoreChecks;

final class AcademicServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'academic';
    }

    public function boot(): void
    {
        parent::boot();

        $bin = $this->app->make(RecycleBin::class);
        $checks = $this->app->make(RestoreChecks::class);

        $bin->register(new RecycleType(
            key: 'academic_year', model: AcademicYear::class, label: 'recycle.types.academic_year', managePermission: 'academic.manage',
            beforeRestore: fn (Model $year) => $checks->year($year),
        ));
        $bin->register(new RecycleType(
            key: 'class', model: SchoolClass::class, label: 'recycle.types.class', managePermission: 'academic.manage',
            beforeRestore: fn (Model $class) => $checks->schoolClass($class),
        ));
        $bin->register(new RecycleType(
            key: 'section', model: Section::class, label: 'recycle.types.section', managePermission: 'academic.manage',
            beforeRestore: fn (Model $section) => $checks->section($section),
        ));
        $bin->register(new RecycleType(
            key: 'subject', model: Subject::class, label: 'recycle.types.subject', managePermission: 'academic.manage',
            beforeRestore: fn (Model $subject) => $checks->subject($subject),
        ));
    }
}
