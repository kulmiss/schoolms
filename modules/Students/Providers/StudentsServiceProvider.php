<?php

declare(strict_types=1);

namespace Modules\Students\Providers;

use App\Access\Access;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Search\SearchRegistry;
use Modules\Students\Models\Student;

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
