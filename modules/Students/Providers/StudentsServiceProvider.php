<?php

declare(strict_types=1);

namespace Modules\Students\Providers;

use App\Access\Access;
use App\Access\FieldAccess;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Search\SearchRegistry;
use Illuminate\Database\Eloquent\Model;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;
use Modules\Students\StudentLimit;

final class StudentsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'students';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(RecycleBin::class)->register(new RecycleType(
            key: 'student',
            model: Student::class,
            label: 'recycle.types.student',
            managePermission: 'students.manage',
            viewPermission: 'students.view',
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

        // Ctrl+K: students by name or number.
        $this->app->make(SearchRegistry::class)->register('students', function (User $user, string $query): array {
            if (! $this->app->make(Access::class)->can($user, 'students.view')) {
                return [];
            }

            $like = addcslashes($query, '%_\\');

            return array_values(Student::query()
                ->where(fn ($q) => $q->where('first_name', 'like', $like.'%')
                    ->orWhere('last_name', 'like', $like.'%')
                    ->orWhere('student_no', 'like', $like.'%'))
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
