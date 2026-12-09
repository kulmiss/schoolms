<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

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
use Modules\Fees\Database\Factories\FeeTypeFactory;

/**
 * A kind of fee: tuition, transport, lunch, exam fee…
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property int $sort
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FeeTypeFactory::class)]
class FeeType extends Model implements RecyclableModel
{
    /** @use HasFactory<FeeTypeFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $fillable = ['school_id', 'name', 'code', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }
}
