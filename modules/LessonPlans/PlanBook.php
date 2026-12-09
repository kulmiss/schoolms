<?php

declare(strict_types=1);

namespace Modules\LessonPlans;

use App\Access\Access;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Teaching;
use Modules\LessonPlans\Models\LessonPlan;

/** Lesson plans: per section, subject and week; approval is a school switch (D159). */
final class PlanBook
{
    public const SUBMITTED = 'lessonplans.submitted';

    public const REVIEWED = 'lessonplans.reviewed';

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly SchoolSettings $settings,
        private readonly Notifier $notifier,
        private readonly CurrentSchool $context,
    ) {}

    public function approvalOn(): bool
    {
        return $this->settings->bool('lessonplans.approval');
    }

    public function reviews(User $user): bool
    {
        return $this->access->can($user, 'lessonplans.review');
    }

    public function membershipOf(User $user): ?int
    {
        return $this->access->membership($user)?->id;
    }

    /** The first day of the school week that holds this day. */
    public function weekOf(string $day): string
    {
        $date = CarbonImmutable::parse($day);
        $start = $this->school()->week_start;

        return $date->subDays(($date->dayOfWeek - $start + 7) % 7)->toDateString();
    }

    /**
     * Sections this person may plan for, each with its subjects (reviewers: every section).
     *
     * @return Collection<int, array{section: Section, subjects: Collection<int, Subject>}>
     */
    public function options(User $user): Collection
    {
        $all = $this->reviews($user);
        $membership = $this->membershipOf($user);
        $sections = Section::query()->with('schoolClass')
            ->when(! $all, fn ($q) => $q->whereIn('id', $this->teaching->sectionsOf($membership)))->get();
        $plan = ClassSubject::query()->with('subject')->whereIn('class_id', $sections->pluck('class_id')->unique())->get()->groupBy('class_id');

        return $sections->sortBy(fn (Section $s): string => $s->label())->values()
            ->map(fn (Section $s): array => ['section' => $s, 'subjects' => ($plan->get($s->class_id) ?? collect())
                ->map(fn (ClassSubject $cs): ?Subject => $cs->subject)->filter()
                ->filter(fn (Subject $subject): bool => $all || $this->teaching->teaches($membership, $s, $subject->id))->sortBy('name')->values()])
            ->filter(fn (array $o): bool => $o['subjects']->isNotEmpty())->values();
    }

    /**
     * Writes a new plan or changes one. With approval on, a change sends an approved plan back to draft.
     *
     * @param  array{section: string, subject: string, week_of: string, topic: string, objectives: string|null, activities: string|null,
     *     resources: string|null, assessment: string|null}  $data
     */
    public function save(User $user, ?LessonPlan $plan, array $data): LessonPlan
    {
        $membership = $this->membershipOf($user) ?? abort(403);
        $section = Section::query()->where('ulid', $data['section'])->first()
            ?? throw ValidationException::withMessages(['section' => __('This class cannot be found.')]);
        $subject = Subject::query()->where('ulid', $data['subject'])->first()
            ?? throw ValidationException::withMessages(['subject' => __('This subject cannot be found.')]);

        if (! $this->reviews($user) && ! $this->teaching->teaches($membership, $section, $subject->id)) {
            throw ValidationException::withMessages(['section' => __('You may only plan for what you teach.')]);
        }

        if (! ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject' => __('This class does not have this subject.')]);
        }

        $week = $this->weekOf($data['week_of']);
        $author = $plan === null ? $membership : $plan->membership_id;
        $twin = LessonPlan::query()->where('membership_id', $author)->where('section_id', $section->id)->where('subject_id', $subject->id)
            ->where('week_of', $week)->when($plan !== null, fn ($q) => $q->whereKeyNot($plan?->id))->exists();
        ! $twin || throw ValidationException::withMessages(['week_of' => __('There is already a plan for this class, subject and week.')]);

        $fields = ['section_id' => $section->id, 'subject_id' => $subject->id, 'week_of' => $week, 'topic' => $data['topic'],
            'objectives' => $data['objectives'], 'activities' => $data['activities'], 'resources' => $data['resources'], 'assessment' => $data['assessment']];

        if ($plan === null) {
            return LessonPlan::query()->create($fields + ['membership_id' => $membership, 'status' => LessonPlan::DRAFT]);
        }

        // With approval on, a changed plan must be looked at again.
        $plan->update($fields + ($this->approvalOn() && $plan->status !== LessonPlan::DRAFT ? ['status' => LessonPlan::DRAFT] : []));

        return $plan;
    }

    /** The author sends a draft (or returned) plan for approval. */
    public function submit(LessonPlan $plan): LessonPlan
    {
        $this->approvalOn() || throw ValidationException::withMessages(['plan' => __('Plans do not need approval in this school.')]);

        return DB::transaction(function () use ($plan): LessonPlan {
            $fresh = LessonPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            in_array($fresh->status, [LessonPlan::DRAFT, LessonPlan::RETURNED], true)
                || throw ValidationException::withMessages(['plan' => __('This plan was already sent.')]);
            $fresh->update(['status' => LessonPlan::SUBMITTED, 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
            $author = (int) Membership::query()->whereKey($fresh->membership_id)->value('user_id');
            $this->notifier->send(self::SUBMITTED, array_values(array_diff($this->access->holders('lessonplans.review'), [$author])),
                Message::lang('lessonplans.notify.submitted.title', 'lessonplans.notify.submitted.body',
                    ['name' => (string) User::query()->whereKey($author)->value('name'), 'topic' => $fresh->topic], '/lesson-plans'));

            return $fresh;
        });
    }

    /** A reviewer approves or sends back with a note; never their own plan. */
    public function review(User $user, LessonPlan $plan, bool $approve, ?string $note): LessonPlan
    {
        $by = $this->membershipOf($user) ?? abort(403);
        $plan->membership_id !== $by || throw ValidationException::withMessages(['plan' => __('Someone else must look at your own plan.')]);
        ($approve || $note !== null) || throw ValidationException::withMessages(['note' => __('Say what to change.')]);

        return DB::transaction(function () use ($plan, $approve, $note, $by): LessonPlan {
            $fresh = LessonPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $fresh->status === LessonPlan::SUBMITTED || throw ValidationException::withMessages(['plan' => __('This plan is not waiting for approval.')]);
            $fresh->update(['status' => $approve ? LessonPlan::APPROVED : LessonPlan::RETURNED, 'review_note' => $note, 'reviewed_by' => $by,
                'reviewed_at' => now()]);
            $this->notifier->send(self::REVIEWED, [(int) Membership::query()->whereKey($fresh->membership_id)->value('user_id')],
                Message::lang($approve ? 'lessonplans.notify.approved.title' : 'lessonplans.notify.returned.title', 'lessonplans.notify.reviewed.body',
                    ['topic' => $fresh->topic], '/lesson-plans'));

            return $fresh;
        });
    }

    /** Who wrote it changes and deletes it; reviewers may delete any. */
    public function mayChange(User $user, LessonPlan $plan): bool
    {
        return $plan->membership_id === $this->membershipOf($user);
    }

    public function maySee(User $user, LessonPlan $plan): bool
    {
        return $this->mayChange($user, $plan) || $this->reviews($user);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
