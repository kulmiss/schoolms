<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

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
use Modules\Finance\Database\Factories\FinanceCategoryFactory;

/**
 * A kind of expense (Rent, Salaries…) or of other income (Donations…). Deleting one sends it to
 * the recycle bin; its entries keep it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind expense|income
 * @property string $name
 * @property int $sort
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FinanceCategoryFactory::class)]
class FinanceCategory extends Model implements RecyclableModel
{
    /** @use HasFactory<FinanceCategoryFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const KINDS = ['expense', 'income'];

    protected $fillable = ['school_id', 'kind', 'name', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }
}
