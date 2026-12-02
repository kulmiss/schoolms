<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Fees\Database\Factories\FeeInstalmentFactory;

/**
 * One part of a fee plan: "Term 1", 15,000.00, due 2026-09-05.
 *
 * @property int $id
 * @property string $ulid
 * @property int $fee_structure_id
 * @property string $name
 * @property int $amount minor units
 * @property Carbon $due_on
 * @property int $sort
 * @property-read FeeStructure|null $structure
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FeeInstalmentFactory::class)]
class FeeInstalment extends Model
{
    /** @use HasFactory<FeeInstalmentFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'fee_structure_id', 'name', 'amount', 'due_on', 'sort'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'due_on' => 'date', 'sort' => 'integer'];
    }

    /**
     * @return BelongsTo<FeeStructure, $this>
     */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }
}
