<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Membership;

/** One teacher while the demo shares out lessons: what they teach and how many lessons they have. */
final class TeacherLoad
{
    public int $lessons = 0;

    public string $subject = 'Class';

    public function __construct(
        public readonly Membership $membership,
        public readonly string $group,
        public readonly ?int $branchId,
    ) {}
}
