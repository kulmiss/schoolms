<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Concerns\RefusesBulkWrites;
use Illuminate\Database\Eloquent\Model;

/**
 * School builder that refuses every bulk change (school data that is append-only,
 * for example the activity log).
 *
 * @template TModel of Model
 *
 * @extends SchoolBuilder<TModel>
 */
class AppendOnlyBuilder extends SchoolBuilder
{
    use RefusesBulkWrites;
}
