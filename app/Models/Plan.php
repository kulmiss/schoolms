<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A price plan (Free / Basic / Pro). Platform-level.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $sort
 * @property int|null $max_students
 * @property int|null $max_branches
 * @property int|null $max_staff
 * @property int|null $storage_mb
 * @property bool $is_active
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    public const FREE = 'free';

    protected $fillable = ['key', 'name', 'sort', 'max_students', 'max_branches', 'max_staff', 'storage_mb', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'max_students' => 'integer',
            'max_branches' => 'integer',
            'max_staff' => 'integer',
            'storage_mb' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
