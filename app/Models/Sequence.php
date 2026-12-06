<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\SequenceFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property int $value
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Sequence extends Model
{
    /** @use HasFactory<SequenceFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'name', 'value'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }
}
