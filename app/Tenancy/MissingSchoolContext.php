<?php

declare(strict_types=1);

namespace App\Tenancy;

use LogicException;

final class MissingSchoolContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('No school is selected. School data cannot be read or written without a school.');
    }
}
