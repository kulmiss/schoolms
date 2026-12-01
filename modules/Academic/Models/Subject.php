<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Academic\Database\Factories\SubjectFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property bool $is_sample
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SubjectFactory::class)]
class Subject extends Model implements RecyclableModel
{
    /** @use HasFactory<SubjectFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $fillable = ['school_id', 'name', 'code', 'is_sample'];

    protected function casts(): array
    {
        return ['is_sample' => 'boolean'];
    }
}
