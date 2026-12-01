<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property mixed $value
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
