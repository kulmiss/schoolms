<?php

declare(strict_types=1);

namespace App\Tenancy;

use LogicException;

final class CrossSchoolWrite extends LogicException
{
    public function __construct()
    {
        parent::__construct('Writing data that belongs to another school is not allowed.');
    }
}
