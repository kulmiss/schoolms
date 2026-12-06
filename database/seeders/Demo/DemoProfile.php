<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;

/**
 * What one demo school looks like. The same profile (and seed) always gives the same school.
 */
final readonly class DemoProfile
{
    /**
     * @param  list<string>  $levels  school levels, in order (KG, primary, secondary, centres)
     * @param  array<string, list<string>>  $sections  level → section names of each class
     * @param  array<string, int>  $perSection  level → students in each section
     * @param  array<string, Branch>  $branchOf  "level:section" → branch (others are at the main branch)
     * @param  array{0: string, 1: string, 2: string}  $previous  last year: name, first day, last day (archived)
     * @param  array{0: string, 1: string, 2: string}  $current  this year: name, first day, last day
     * @param  list<int>  $weekdays  school days, 0 = Sunday … 6 = Saturday
     * @param  list<array{membership: Membership, group: string, branch: Branch|null}>  $presetTeachers  existing teachers and what they teach ("level:CODE")
     * @param  list<array{0: Membership, 1: string, 2: string}>  $otherStaff  membership, job title, department
     * @param  list<array{0: string, 1: string, 2: string}>  $holidays  name, first day, last day (whole school)
     * @param  bool  $perLessonThisYear  this year attendance is taken in every lesson (needs the timetable)
     */
    public function __construct(
        public string $region,
        public string $phone,
        public int $seed,
        public array $levels,
        public array $sections,
        public array $perSection,
        public string $teacherPrefix,
        public int $alumni,
        public int $left,
        public array $branchOf = [],
        public array $previous = ['2025/2026', '2025-09-01', '2026-07-31'],
        public array $current = ['2026/2027', '2026-09-01', '2027-07-31'],
        public int $terms = 3,
        public string $termWord = 'Term',
        public array $weekdays = [1, 2, 3, 4, 5],
        public string $dayStarts = '08:00',
        public int $periods = 8,
        public int $lessonMinutes = 40,
        public array $presetTeachers = [],
        public ?User $parentUser = null,
        public array $otherStaff = [],
        public array $holidays = [],
        public bool $perLessonThisYear = false,
    ) {}
}
