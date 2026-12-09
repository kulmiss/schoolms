<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * Marks a model whose rows can be added but never changed or removed
 * (for example the activity log). Its builder is AppendOnlyBuilder.
 */
interface AppendOnly {}
