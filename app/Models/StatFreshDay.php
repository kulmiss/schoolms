<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\StatFreshDayFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A past day whose totals from one source are up to date (see App\Stats\Stats).
 *
 * @property int $id
 * @property string $source
 * @property string $on_date
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class StatFreshDay extends Model
{
    /** @use HasFactory<StatFreshDayFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'source', 'on_date'];
}
