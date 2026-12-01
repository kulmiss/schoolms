<?php

declare(strict_types=1);

namespace App\Platform;

use App\Tenancy\Concerns\RefusesBulkWrites;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
class PlatformLogBuilder extends Builder
{
    use RefusesBulkWrites;
}
