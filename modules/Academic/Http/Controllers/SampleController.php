<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers;

use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\SampleData;

/**
 * Setup wizard: example classes and subjects for the school's levels, and one click to remove them (D69).
 * Removing is refused once students or lessons use them (then they are real data).
 */
final class SampleController extends Controller
{
    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly ActivityLog $activity,
    ) {}

    public function store(): JsonResponse
    {
        $levels = $this->settings->get('school.levels');
        $levels = is_array($levels) ? $levels : [];

        if ($levels === []) {
            abort(422, __('Choose the school levels first (for example primary).'));
        }

        if (SchoolClass::query()->exists()) {
            abort(409, __('This school already has classes. Sample classes are only for an empty school.'));
        }

        $catalog = SampleData::levels();

        $count = DB::transaction(function () use ($levels, $catalog): array {
            $classes = 0;
            $subjects = [];
            $sort = 0;

            $this->activity->quietly(function () use ($levels, $catalog, &$classes, &$subjects, &$sort): void {
                foreach ($levels as $level) {
                    $plan = $catalog[$level] ?? null;

                    if ($plan === null) {
                        continue;
                    }

                    foreach ($plan['subjects'] as [$name, $code]) {
                        $subjects[$code] ??= Subject::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_sample' => true]);
                    }

                    foreach ($plan['classes'] as $name) {
                        $class = SchoolClass::query()->create(['name' => $name, 'level' => $level, 'sort' => $sort += 10, 'is_sample' => true]);
                        Section::query()->create(['class_id' => $class->id, 'name' => 'A']);
                        $classes++;

                        foreach ($plan['subjects'] as [, $code, $perWeek, $elective]) {
                            ClassSubject::query()->create([
                                'class_id' => $class->id,
                                'subject_id' => $subjects[$code]->id,
                                'is_elective' => $elective,
                                'periods_per_week' => $perWeek,
                            ]);
                        }
                    }
                }
            });

            return ['classes' => $classes, 'subjects' => count($subjects)];
        });

        $this->activity->record('academic.sample_added', null, ['classes' => ['new' => $count['classes']], 'subjects' => ['new' => $count['subjects']]]);

        return response()->json($count, 201);
    }

    public function destroy(): JsonResponse
    {
        $classes = SchoolClass::query()->withTrashed()->where('is_sample', true)->get();
        $classIds = $classes->pluck('id')->all();
        $sections = Section::query()->withTrashed()->whereIn('class_id', $classIds)->pluck('id')->all();

        if ($sections !== [] && (DB::table('enrollments')->whereIn('section_id', $sections)->exists()
            || (DB::getSchemaBuilder()->hasTable('timetable_entries') && DB::table('timetable_entries')->whereIn('section_id', $sections)->exists()))) {
            abort(409, __('Students or lessons already use the sample classes. Change or delete them one by one on the Classes page.'));
        }

        $subjects = Subject::query()->withTrashed()->where('is_sample', true)
            ->whereNotIn('id', ClassSubject::query()->whereNotIn('class_id', $classIds)->select('subject_id'))->get();

        DB::transaction(function () use ($classes, $subjects): void {
            $this->activity->quietly(function () use ($classes, $subjects): void {
                foreach ($classes as $class) {
                    ClassSubject::query()->where('class_id', $class->id)->get()->each->delete();
                    Section::query()->withTrashed()->where('class_id', $class->id)->get()->each->forceDelete();
                    $class->forceDelete();
                }

                foreach ($subjects as $subject) {
                    $subject->forceDelete();
                }
            });
        });

        $this->activity->record('academic.sample_removed', null, ['classes' => ['old' => $classes->count()], 'subjects' => ['old' => $subjects->count()]]);

        return response()->json(['classes' => $classes->count(), 'subjects' => $subjects->count()]);
    }
}
