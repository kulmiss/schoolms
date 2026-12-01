<?php

declare(strict_types=1);

namespace Modules\Students\Providers;

use App\Access\Access;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Search\SearchRegistry;
use Illuminate\Database\Eloquent\Model;
use Modules\Students\Models\Student;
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
