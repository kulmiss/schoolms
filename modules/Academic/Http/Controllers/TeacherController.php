<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;

/**
 * What a teacher teaches (D64): sections, all subjects or one subject.
 * Together with "class teacher of" this decides which students a teacher sees.
 */
final class TeacherController extends Controller
{
    private const MAX = 100;

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
    ) {}

    public function show(Membership $membership): JsonResponse
    {
        return response()->json($this->present($this->staff($membership)));
    }

    public function update(Request $request, Membership $membership): JsonResponse
    {
        $membership = $this->staff($membership);
        $request->validate([
            'assignments' => ['present', 'array', 'max:'.self::MAX],
            'assignments.*.section' => ['required', 'string'],
            'assignments.*.subject' => ['nullable', 'string'],
        ]);

        $wanted = [];

        foreach ((array) $request->input('assignments', []) as $i => $item) {
            $section = Section::query()->with('schoolClass')->where('ulid', (string) data_get($item, 'section'))->first()
                ?? throw ValidationException::withMessages(["assignments.$i.section" => __('Unknown section.')]);
            $subjectUlid = data_get($item, 'subject');
            $subject = null;

            if ($subjectUlid !== null) {
                $subject = Subject::query()->where('ulid', (string) $subjectUlid)->first();
                $offered = $subject !== null && ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subject->id)->exists();

                if (! $offered) {
                    throw ValidationException::withMessages(["assignments.$i.subject" => __('This class does not have this subject.')]);
                }
            }

            // The same pair twice counts once.
            $wanted[$section->id.':'.($subject->id ?? 0)] = ['section' => $section, 'subject' => $subject];
        }

        DB::transaction(function () use ($membership, $wanted): void {
            $before = $this->labels($membership);
            TeacherAssignment::query()->where('membership_id', $membership->id)->get()->each->delete();

            foreach ($wanted as $pair) {
                TeacherAssignment::query()->create([
                    'membership_id' => $membership->id,
                    'section_id' => $pair['section']->id,
                    'subject_id' => $pair['subject']?->id,
                ]);
            }

            $after = $this->labels($membership);

            if ($before !== $after) {
                $this->activity->record('teacher.assignments_changed', ['type' => 'member', 'id' => $membership->ulid, 'label' => $membership->user?->name], [
                    'teaches' => ['old' => $before, 'new' => $after],
                ]);
            }
        });

        return response()->json($this->present($membership));
    }

    /** Only active staff have teaching assignments. */
    private function staff(Membership $membership): Membership
    {
        $membership->loadMissing('user');

        if ($membership->status !== Membership::STATUS_ACTIVE || $membership->user === null || ! $this->access->isStaff($membership->user)) {
            abort(404);
        }

        return $membership;
    }

    /**
     * @return list<string>
     */
    private function labels(Membership $membership): array
    {
        $labels = TeacherAssignment::query()->with(['section.schoolClass', 'subject'])
            ->where('membership_id', $membership->id)->get()
            ->filter(fn (TeacherAssignment $a): bool => $a->section !== null)
            ->map(fn (TeacherAssignment $a): string => (string) $a->section?->label().($a->subject === null ? '' : ' · '.$a->subject->name))
            ->values()->all();
        sort($labels);

        return $labels;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Membership $membership): array
    {
        return [
            'class_teacher_of' => Section::query()->with('schoolClass')->where('class_teacher_id', $membership->id)->get()
                ->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->label()])->values()->all(),
            'assignments' => TeacherAssignment::query()->with(['section.schoolClass', 'subject'])
                ->where('membership_id', $membership->id)->orderBy('id')->get()
                ->filter(fn (TeacherAssignment $a): bool => $a->section !== null)
                ->map(fn (TeacherAssignment $a): array => [
                    'section' => ['id' => (string) $a->section?->ulid, 'name' => (string) $a->section?->label()],
                    'subject' => $a->subject === null ? null : ['id' => $a->subject->ulid, 'name' => $a->subject->name],
                ])->values()->all(),
        ];
    }
}
