<?php

declare(strict_types=1);

namespace Modules\Timetable;

use App\Access\DefaultRoles;
use App\Models\Membership;
use Illuminate\Database\Eloquent\Collection;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;

/** Staff who can teach, for the lesson form and for substitutes. */
final class StaffList
{
    /**
     * Everyone who can teach; people assigned to the section first.
     *
     * @return list<array{id: string, name: string, assigned: bool}>
     */
    public function forSection(Section $section): array
    {
        $assigned = array_values(array_map(intval(...), TeacherAssignment::query()->where('section_id', $section->id)->pluck('membership_id')->all()));

        if ($section->class_teacher_id !== null) {
            $assigned[] = $section->class_teacher_id;
        }

        return $this->present($this->all(), $assigned);
    }

    /**
     * Staff free at a period on a date: no lesson of their own then (unless someone covers it),
     * and not already covering another lesson then. The absent teacher is left out.
     *
     * @return list<array{id: string, name: string, assigned: bool}>
     */
    public function freeAt(TimetableEntry $lesson, string $date): array
    {
        $atThatTime = TimetableEntry::query()->where('academic_year_id', $lesson->academic_year_id)
            ->where('weekday', $lesson->weekday)->where('period_id', $lesson->period_id)->get();
        $subs = Substitution::query()->where('on_date', $date)->whereIn('timetable_entry_id', $atThatTime->pluck('id'))->get()->keyBy('timetable_entry_id');

        $busy = [];

        foreach ($atThatTime as $entry) {
            if ($entry->teacher_id !== null && ! $subs->has($entry->id)) {
                $busy[] = $entry->teacher_id;
            }
        }

        foreach ($subs as $sub) {
            if ($sub->substitute_id !== null && $sub->timetable_entry_id !== $lesson->id) {
                $busy[] = $sub->substitute_id;
            }
        }

        if ($lesson->teacher_id !== null) {
            $busy[] = $lesson->teacher_id;
        }

        $section = $lesson->section;
        $assigned = $section === null ? [] : array_values(array_map(intval(...), TeacherAssignment::query()->where('section_id', $section->id)->pluck('membership_id')->all()));

        if ($section?->class_teacher_id !== null) {
            $assigned[] = $section->class_teacher_id;
        }

        return $this->present($this->all()->reject(fn (Membership $m): bool => in_array($m->id, $busy, true)), $assigned);
    }

    /**
     * Everyone who can teach, by name.
     *
     * @return list<array{id: string, name: string, assigned: bool}>
     */
    public function everyone(): array
    {
        return $this->present($this->all(), []);
    }

    public function isFree(TimetableEntry $lesson, string $date, Membership $person): bool
    {
        return in_array($person->ulid, array_column($this->freeAt($lesson, $date), 'id'), true);
    }

    /**
     * Active members with a staff role or a custom role.
     *
     * @return Collection<int, Membership>
     */
    private function all(): Collection
    {
        return Membership::query()->with('user')
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereHas('roleAssignments.role', fn ($r) => $r->whereIn('key', DefaultRoles::STAFF)->orWhereNull('key'))
            ->get();
    }

    /**
     * @param  Collection<int, Membership>  $people
     * @param  list<int>  $assigned
     * @return list<array{id: string, name: string, assigned: bool}>
     */
    private function present(Collection $people, array $assigned): array
    {
        return array_values($people->map(fn (Membership $m): array => [
            'id' => $m->ulid,
            'name' => (string) $m->user?->name,
            'assigned' => in_array($m->id, $assigned, true),
        ])->sortBy([['assigned', 'desc'], ['name', 'asc']])->values()->all());
    }
}
