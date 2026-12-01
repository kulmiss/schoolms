<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Modules\Students\Models\Family;
use Modules\Students\Models\Guardian;

/** A demo family: the record, the children's family name, the guardians and how many children so far. */
final class DemoFamily
{
    public int $children = 1;

    /**
     * @param  list<array{0: Guardian, 1: string}>  $guardians  guardian and relation
     */
    public function __construct(
        public readonly Family $family,
        public readonly string $surname,
        public readonly array $guardians,
    ) {}
}
