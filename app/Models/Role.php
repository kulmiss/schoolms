<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property string|null $key
 * @property string $name
 * @property string|null $description
 * @property bool $is_system
 * @property list<string> $permissions
 * @property array<string, string> $field_access
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = ['school_id', 'key', 'name', 'description', 'is_system', 'permissions', 'field_access'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'permissions' => 'array',
            'field_access' => 'array',
        ];
    }
}
