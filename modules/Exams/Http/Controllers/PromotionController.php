<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\PromotionItem;
use Modules\Exams\Models\PromotionRun;
use Modules\Exams\Promotions;
use Modules\Students\Enrollments;

/**
 * Year-end promotion (D81): start a run, review the suggestions, save. Promotion moves
 * the whole school, so it needs the right for every branch, not just one.
 */
final class PromotionController extends Controller
{
    public function __construct(
        private readonly Promotions $promotions,
        private readonly Access $access,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $this->allowed($request);
        $data = $request->validate(['from' => ['required', 'string']]);
        $from = AcademicYear::query()->where('ulid', $data['from'])->firstOrFail();
        $run = PromotionRun::query()->where('from_year_id', $from->id)->first();

        return response()->json($this->present($from, $run));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->allowed($request);
        $data = $request->validate(['from' => ['required', 'string'], 'to' => ['required', 'string']]);
        $from = AcademicYear::query()->where('ulid', $data['from'])->first();
        $to = AcademicYear::query()->where('ulid', $data['to'])->first();

        if ($from === null || $to === null) {
            throw ValidationException::withMessages(['from' => __('Unknown school year.')]);
        }

        $run = $this->promotions->start($user, $from, $to);
        $progress = $this->promotions->prepare($run);

        return response()->json($this->present($from, $run->refresh(), $progress), 201);
    }

    /** One more round of making the list (the screen asks until it is ready). */
    public function prepare(Request $request, PromotionRun $run): JsonResponse
    {
        $this->allowed($request);
        $progress = $this->promotions->prepare($run);

        return response()->json($this->present(AcademicYear::query()->findOrFail($run->from_year_id), $run->refresh(), $progress));
    }

    public function decide(Request $request, PromotionRun $run): JsonResponse
    {
        $this->allowed($request);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*' => ['string', 'distinct'],
            'decision' => ['required', 'string', Rule::in(PromotionItem::DECISIONS)],
            'section' => ['nullable', 'string'],
        ]);
        $items = PromotionItem::query()->where('promotion_run_id', $run->id)->whereIn('ulid', $data['items'])->get();

        if ($items->count() !== count($data['items'])) {
            throw ValidationException::withMessages(['items' => __('Some students are not in this list. Reload the page.')]);
        }

        $section = isset($data['section']) ? Section::query()->where('ulid', $data['section'])->first() : null;

        if (isset($data['section']) && $section === null) {
            throw ValidationException::withMessages(['section' => __('Unknown section.')]);
        }

        DB::transaction(fn () => $this->promotions->decide($run, $items, $data['decision'], $section));

        return response()->json($this->present(AcademicYear::query()->findOrFail($run->from_year_id), $run->refresh()));
    }

    public function apply(Request $request, PromotionRun $run): JsonResponse
    {
        $user = $this->allowed($request);
        $counts = $this->promotions->apply($user, $run);

        return response()->json(['counts' => $counts] + $this->present(AcademicYear::query()->findOrFail($run->from_year_id), $run->refresh()));
    }

    /** Throws the draft away (for example to start again after fixing marks). */
    public function destroy(Request $request, PromotionRun $run): JsonResponse
    {
        $this->allowed($request);

        if ($run->status === 'done') {
            throw ValidationException::withMessages(['run' => __('These students were already moved up.')]);
        }

        DB::transaction(function () use ($run): void {
            PromotionItem::query()->where('promotion_run_id', $run->id)->delete();
            $run->delete();
        });

        return response()->json(null, 204);
    }

    private function allowed(Request $request): User
    {
        $user = $this->currentUser($request);
        // Branch-only rights are not enough: a run covers every branch.
        $this->access->can($user, 'exams.promote') || abort(403, __('Moving students up needs the right for the whole school.'));

        return $user;
    }

    /**
     * @param  array{done: int, total: int}|null  $progress
     * @return array<string, mixed>
     */
    private function present(AcademicYear $from, ?PromotionRun $run, ?array $progress = null): array
    {
        $later = AcademicYear::query()->where('starts_on', '>', $from->starts_on->toDateString())->whereNull('archived_at')
            ->orderBy('starts_on')->get();
        $sections = Section::query()->with('schoolClass')->get()
            ->filter(fn (Section $s): bool => $s->schoolClass !== null)
            ->sortBy(fn (Section $s): string => sprintf('%05d %s %s', $s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name));
        $result = [
            'from' => ['id' => $from->ulid, 'name' => $from->name, 'archived' => $from->isArchived(), 'current' => (bool) $from->is_current],
            'years' => $later->map(fn (AcademicYear $y): array => ['id' => $y->ulid, 'name' => $y->name, 'current' => (bool) $y->is_current])->values()->all(),
            'sections' => $sections->map(fn (Section $s): array => ['id' => $s->ulid, 'label' => Enrollments::sectionLabel($s),
                'class' => $s->schoolClass?->ulid, 'capacity' => $s->capacity])->values()->all(),
            'subjects' => Subject::query()->orderBy('name')->get(['ulid', 'name'])->map(fn (Subject $s): array => ['id' => $s->ulid, 'name' => $s->name])->all(),
            'rules' => $this->promotions->rules(),
            // Suggestions use every mark of the year; unpublished exams may still change.
            'unpublished_exams' => Exam::query()->where('academic_year_id', $from->id)->where('status', '!=', 'published')->count(),
            'run' => null,
        ];

        if ($run === null) {
            return $result;
        }

        $to = AcademicYear::query()->find($run->to_year_id);

        if ($run->status === 'preparing') {
            $result['run'] = ['id' => $run->ulid, 'status' => $run->status, 'done_at' => null, 'items' => [], 'fill' => [],
                'to' => $to === null ? null : ['id' => $to->ulid, 'name' => $to->name, 'current' => (bool) $to->is_current, 'archived' => $to->isArchived()],
                'progress' => $progress ?? ['done' => PromotionItem::query()->where('promotion_run_id', $run->id)->count(), 'total' => null]];

            return $result;
        }

        $items = PromotionItem::query()->with(['student', 'fromSection.schoolClass', 'toSection.schoolClass'])
            ->where('promotion_run_id', $run->id)->get()
            ->sortBy(fn (PromotionItem $i): string => sprintf('%05d %s %s|%s %s', $i->fromSection?->schoolClass->sort ?? 0,
                $i->fromSection->schoolClass->name ?? '', $i->fromSection->name ?? '', $i->student->last_name ?? '', $i->student->first_name ?? ''));

        $ulids = Section::query()->withTrashed()->pluck('ulid', 'id');
        $defaults = [];

        foreach ($items->pluck('fromSection')->filter()->unique('id') as $from) {
            $defaults[$from->id] = array_map(fn (?int $id): ?string => $id === null ? null : $ulids->get($id), $this->promotions->defaults($from));
        }

        $result['run'] = [
            'id' => $run->ulid,
            'status' => $run->status,
            'to' => $to === null ? null : ['id' => $to->ulid, 'name' => $to->name, 'current' => (bool) $to->is_current, 'archived' => $to->isArchived()],
            'done_at' => $run->done_at?->toIso8601String(),
            'items' => $items->map(fn (PromotionItem $i): array => [
                'id' => $i->ulid,
                'student' => ['id' => $i->student?->ulid, 'name' => $i->student?->fullName() ?? '', 'student_no' => $i->student?->student_no,
                    'status' => $i->student?->status],
                'from_section' => ['id' => $i->fromSection?->ulid, 'label' => Enrollments::sectionLabel($i->fromSection)],
                'average' => $i->average === null ? null : (float) $i->average,
                'failed' => $i->failed,
                'reason' => $i->reason,
                'suggestion' => $i->suggestion,
                'decision' => $i->decision,
                'to_section' => $i->toSection === null ? null : ['id' => $i->toSection->ulid, 'label' => Enrollments::sectionLabel($i->toSection)],
                'defaults' => $defaults[$i->from_section_id] ?? ['promote' => null, 'repeat' => null],
            ])->values()->all(),
            'fill' => array_map(fn (array $f): array => ['section' => $f['section']->ulid, 'label' => Enrollments::sectionLabel($f['section']),
                'planned' => $f['planned'], 'capacity' => $f['capacity']], $this->promotions->fill($run)),
        ];

        return $result;
    }
}
