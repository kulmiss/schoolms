<?php

declare(strict_types=1);

namespace Modules\Behaviour;

use App\Access\Access;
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
use Modules\Academic\Teaching;
use Modules\Behaviour\Models\BehaviourCategory;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/** Behaviour records: who may write and see them, the category list, telling parents (D145–D148). */
final class BehaviourBook
{
    public const TOLD_PARENT = 'behaviour.parent';

    /** The ready list a school starts with (D148); the school renames or hides them. */
    public const DEFAULTS = [
        'merit' => ['Helping others', 'Good work', 'Kindness', 'Leadership', 'Good effort'],
        'incident' => ['Late to class', 'Homework not done', 'Disrupting class', 'Unkind to others', 'Uniform'],
    ];

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly Families $families,
        private readonly Notifier $notifier,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    public function manages(User $user): bool
    {
        return $this->access->can($user, 'behaviour.manage');
    }

    public function membershipOf(User $user): ?int
    {
        return $this->access->membership($user)?->id;
    }

    /**
     * The school's categories (made from the ready list the first time).
     *
     * @return Collection<int, BehaviourCategory>
     */
    public function categories(): Collection
    {
        if (! BehaviourCategory::query()->exists()) {
            DB::transaction(function (): void {
                // Locked check again: two first visits at once must not make the list twice.
                if (BehaviourCategory::query()->lockForUpdate()->exists()) {
                    return;
                }

                foreach (self::DEFAULTS as $kind => $names) {
                    foreach ($names as $i => $name) {
                        BehaviourCategory::query()->create(['kind' => $kind, 'name' => $name, 'position' => $i + 1]);
                    }
                }
            });
        }

        return BehaviourCategory::query()->orderBy('kind')->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Students this person may write for: every student (behaviour.manage), or those in the sections they teach now.
     *
     * @return list<int>|null null = every student
     */
    public function studentScope(User $user): ?array
    {
        if ($this->manages($user)) {
            return null;
        }

        $year = Enrollments::currentYear();
        $sections = $this->teaching->sectionsOf($this->membershipOf($user));

        if ($year === null || $sections === [] || ! $this->access->can($user, 'behaviour.record')) {
            return [];
        }

        return array_values(Enrollment::query()->where('academic_year_id', $year->id)->whereIn('section_id', $sections)->whereNull('ends_on')
            ->pluck('student_id')->map(intval(...))->unique()->all());
    }

    public function mayWriteFor(User $user, int $studentId): bool
    {
        $scope = $this->studentScope($user);

        return $scope === null || in_array($studentId, $scope, true);
    }

    /** Who wrote it, or behaviour.manage. */
    public function mayChange(User $user, BehaviourRecord $record): bool
    {
        return $this->manages($user) || ($record->recorded_by !== null && $record->recorded_by === $this->membershipOf($user));
    }

    /**
     * Writes one record per student. Parents are told when the school allows it and the writer left it ticked (D146).
     *
     * @param  list<string>  $studentUlids
     * @param  array{category: string, happened_on: string, details: string|null, staff_note: string|null, shared: bool, tell_parents: bool}  $data
     * @return list<BehaviourRecord>
     */
    public function record(User $user, array $studentUlids, array $data): array
    {
        $students = Student::query()->whereIn('ulid', $studentUlids)->get();

        if ($students->isEmpty() || $students->count() !== count(array_unique($studentUlids))) {
            throw ValidationException::withMessages(['students' => __('One of the students cannot be found.')]);
        }

        foreach ($students as $student) {
            $this->mayWriteFor($user, $student->id)
                || throw ValidationException::withMessages(['students' => __('You may only write for students you teach.')]);
        }

        $category = $this->activeCategory($data['category']);
        $this->checkDay($data['happened_on']);
        // Parents may open what they were told about (QUESTIONS.md).
        $shared = $data['shared'] || $data['tell_parents'];

        $made = DB::transaction(fn (): array => array_values($students->map(fn (Student $s): BehaviourRecord => BehaviourRecord::query()->create([
            'student_id' => $s->id, 'category_id' => $category->id, 'kind' => $category->kind, 'happened_on' => $data['happened_on'],
            'details' => $data['details'], 'staff_note' => $data['staff_note'], 'shared' => $shared, 'tell_parents' => $data['tell_parents'],
            'recorded_by' => $this->membershipOf($user)]))->all()));

        foreach ($made as $record) {
            $this->tellIfDue($record, $category);
        }

        return $made;
    }

    /**
     * @param  array{category: string, happened_on: string, details: string|null, staff_note: string|null, shared: bool, tell_parents: bool}  $data
     */
    public function change(BehaviourRecord $record, array $data): BehaviourRecord
    {
        // An old record keeps its category even if the school has hidden it since.
        $current = $record->category;
        $category = $current !== null && $current->ulid === $data['category'] ? $current : $this->activeCategory($data['category']);
        $this->checkDay($data['happened_on']);
        $record->update(['category_id' => $category->id, 'kind' => $category->kind, 'happened_on' => $data['happened_on'],
            'details' => $data['details'], 'staff_note' => $data['staff_note'], 'shared' => $data['shared'] || $data['tell_parents'],
            'tell_parents' => $data['tell_parents']]);
        // Ticked later: told now (once).
        $this->tellIfDue($record, $category);

        return $record;
    }

    /**
     * What the family sees (D147): shared records only, newest first.
     *
     * @return Collection<int, BehaviourRecord>
     */
    public function forFamily(int $studentId): Collection
    {
        return BehaviourRecord::query()->with('category')->where('student_id', $studentId)->where('shared', true)
            ->orderByDesc('happened_on')->orderByDesc('id')->get();
    }

    private function activeCategory(string $ulid): BehaviourCategory
    {
        return BehaviourCategory::query()->where('ulid', $ulid)->where('active', true)->first()
            ?? throw ValidationException::withMessages(['category' => __('Choose a category.')]);
    }

    private function checkDay(string $day): void
    {
        $today = CarbonImmutable::now($this->school()->timezone)->toDateString();

        if ($day > $today || $day < CarbonImmutable::parse($today)->subYear()->toDateString()) {
            throw ValidationException::withMessages(['happened_on' => __('The day must be from one year ago to today.')]);
        }
    }

    private function tellIfDue(BehaviourRecord $record, BehaviourCategory $category): void
    {
        if (! $record->tell_parents || $record->told_at !== null || ! $this->settings->bool('behaviour.tell_parents')) {
            return;
        }

        $record->update(['told_at' => now()]);
        $this->notifier->send(self::TOLD_PARENT, $this->families->parentsOf([$record->student_id]), Message::lang(
            $category->kind === 'merit' ? 'behaviour.notify.merit.title' : 'behaviour.notify.incident.title', 'behaviour.notify.body',
            ['name' => (string) Student::query()->whereKey($record->student_id)->value('first_name'), 'category' => $category->name],
            '/portal/behaviour/'.Student::query()->whereKey($record->student_id)->value('ulid')));
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
