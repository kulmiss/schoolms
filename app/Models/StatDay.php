<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\StatDayFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One number of one day, made by a module for dashboards (see App\Stats\Stats).
 *
 * @property int $id
 * @property string $source
 * @property string $on_date
 * @property string $dim
 * @property string $metric
 * @property int $value
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class StatDay extends Model
{
    /** @use HasFactory<StatDayFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'source', 'on_date', 'dim', 'metric', 'value'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }
}
