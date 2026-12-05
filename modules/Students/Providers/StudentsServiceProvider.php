<?php

declare(strict_types=1);

namespace Modules\Students\Providers;

use App\Access\Access;
use App\Access\FieldAccess;
use App\Billing\Usage;
use App\Dashboard\DashboardWidgets;
use App\Imports\ImportRegistry;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\Onboarding\OnboardingSteps;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Reports\ReportCatalog;
use App\Search\NameSearch;
use App\Search\SearchRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use Modules\Students\Dashboard\EnrolmentWidget;
use Modules\Students\FieldGuard;
use Modules\Students\Http\Middleware\EnforceStudentScope;
use Modules\Students\Imports\GuardianImporter;
use Modules\Students\Imports\StudentImporter;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;
use Modules\Students\Reports\StudentListReport;
use Modules\Students\StudentLimit;
use Modules\Students\StudentScope;

final class StudentsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'students';
    }

    public function register(): void
    {
        parent::register();
        $this->app->scoped(StudentScope::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('students.scope', EnforceStudentScope::class);
        parent::boot();
        $this->app->make(OnboardingSteps::class)->register('students.add', 'students', 'students.manage', OnboardingSteps::STAFF, '/students', 20,
            fn (): bool => Student::query()->exists());
        $this->app->make(ReportCatalog::class)->register('students.list', StudentListReport::class);
        $this->app->make(DashboardWidgets::class)->register('students.enrolment', 'students', EnrolmentWidget::class);
        // Plan use: only active students count against the limit (as in StudentLimit).
        $this->app->make(Usage::class)->register('students', fn (): int => Student::query()->where('status', 'active')->count());

        $this->app->make(RecycleBin::class)->register(new RecycleType(
            key: 'student',
            model: Student::class,
            label: 'recycle.types.student',
            managePermission: 'students.manage',
            // Teachers who see only their classes never browse all deleted students.
            viewPermission: 'students.view_all',
            // A restored active student must still fit in the plan.
            beforeRestore: function (Model $student): void {
                if ($student instanceof Student && $student->status === 'active') {
                    $this->app->make(StudentLimit::class)->assertRoomForOne();
                }
            },
        ));

        // Documents: only people who manage students see them in the bin, and may bring them back
        // only with the right to change documents, and only while the student is not in the bin.
        $this->app->make(RecycleBin::class)->register(new RecycleType(
            key: 'student_document',
            model: StudentDocument::class,
            label: 'recycle.types.student_document',
            managePermission: 'students.manage',
            viewPermission: 'students.manage',
            beforeRestore: function (Model $document, User $user): void {
                if ($this->app->make(FieldGuard::class)->level($user, 'students.documents') !== FieldAccess::Edit) {
                    abort(403, __('You may not change these details.'));
                }

                if ($document instanceof StudentDocument && ! Student::query()->whereKey($document->student_id)->exists()) {
                    abort(409, __('Restore the student first.'));
                }
            },
        ));

        // Excel/CSV imports (the Imports module shows them when it is on).
        $imports = $this->app->make(ImportRegistry::class);
        $imports->register('students', StudentImporter::class, 10);
        $imports->register('guardians', GuardianImporter::class, 20);

        // Ctrl+K: students by name or number.
        $this->app->make(SearchRegistry::class)->register('students', function (User $user, string $query): array {
            if (! $this->app->make(Access::class)->can($user, 'students.view')) {
                return [];
            }

            return array_values($this->app->make(StudentScope::class)->apply(Student::query(), $user)
                ->where(fn ($q) => NameSearch::apply($q, $query, ['first_name', 'middle_name', 'last_name'], ['student_no']))
                ->orderBy('last_name')->orderBy('first_name')
                ->limit(8)
                ->get()
                ->map(fn (Student $s): array => [
                    'id' => $s->ulid,
                    'title' => $s->fullName(),
                    'subtitle' => $s->student_no,
                    'url' => '/students/'.$s->ulid,
                ])
                ->all());
        });
    }
}
