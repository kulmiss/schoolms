<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property bool $is_main
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Branch extends Model implements RecyclableModel
{
    /** @use HasFactory<BranchFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $fillable = ['school_id', 'name', 'code', 'is_main'];

    protected function casts(): array
    {
        return ['is_main' => 'boolean'];
    }
}
