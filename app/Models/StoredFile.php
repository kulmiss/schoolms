<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A private file of a school. Read only through App\Files\PrivateFiles (never a public URL).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $disk
 * @property string $path
 * @property string $purpose
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property int|null $created_by
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StoredFileFactory::class)]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'disk', 'path', 'purpose', 'original_name', 'mime', 'size', 'created_by'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'created_by' => 'integer'];
    }
}
