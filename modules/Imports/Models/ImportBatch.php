<?php

declare(strict_types=1);

namespace Modules\Imports\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Imports\Database\Factories\ImportBatchFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $type
 * @property string $file_name
 * @property array{lines: list<int>, rows: list<array<string, string|null>>} $rows
 * @property int $created_by
 * @property Carbon|null $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ImportBatchFactory::class)]
class ImportBatch extends Model
{
    /** @use HasFactory<ImportBatchFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    /** Batches older than this are deleted. */
    public const KEEP_HOURS = 24;

    protected $fillable = ['school_id', 'type', 'file_name', 'rows', 'created_by'];

    protected function casts(): array
    {
        return ['rows' => 'encrypted:array', 'created_by' => 'integer'];
    }
}
