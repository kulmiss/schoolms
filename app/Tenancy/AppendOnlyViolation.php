<?php

declare(strict_types=1);

namespace App\Tenancy;

use LogicException;

final class AppendOnlyViolation extends LogicException
{
    public function __construct(string $what)
    {
        parent::__construct("[$what] is append-only: rows cannot be changed, removed or bulk-inserted.");
    }
}
