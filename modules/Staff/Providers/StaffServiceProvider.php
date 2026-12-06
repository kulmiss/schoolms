<?php

declare(strict_types=1);

namespace Modules\Staff\Providers;

use App\Access\DefaultRoles;
use App\Activity\ActivityLog;
use App\Imports\ImportRegistry;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\School;
use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Tenancy\CurrentSchool;
use Modules\Staff\Imports\StaffImporter;
use Modules\Staff\Models\StaffDocument;
use Modules\Staff\StaffProfiles;

final class StaffServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'staff';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(RecycleBin::class)->register(new RecycleType(
            key: 'staff_document',
            model: StaffDocument::class,
            label: 'recycle.types.staff_document',
            managePermission: 'staff.manage',
            viewPermission: 'staff.manage',
        ));

        // Excel/CSV import of staff (invitations).
        $this->app->make(ImportRegistry::class)->register('staff', StaffImporter::class, 30);

        // Someone gets a staff role (or a custom role): their staff record is made at once (D65).
        MembershipRole::created(function (MembershipRole $assignment): void {
            $school = School::query()->find($assignment->school_id);

            if ($school === null) {
                return;
            }

            $this->app->make(CurrentSchool::class)->runAs($school, function () use ($assignment): void {
                $role = Role::query()->find($assignment->role_id);
                $membership = Membership::query()->find($assignment->membership_id);

                if ($role === null || $membership === null || ($role->key !== null && ! in_array($role->key, DefaultRoles::STAFF, true))) {
                    return;
                }

                $this->app->make(ActivityLog::class)->quietly(fn () => $this->app->make(StaffProfiles::class)->ensure($membership));
            });
        });
    }
}
