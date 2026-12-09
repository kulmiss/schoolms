<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Database\Factories\ModuleInstallFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $module_key
 * @property string $version
 * @property list<string>|null $granted
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class ModuleInstall extends Model
{
    /** @use HasFactory<ModuleInstallFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'module_key', 'version', 'granted'];

    protected function casts(): array
    {
        return ['granted' => 'array'];
    }
}
