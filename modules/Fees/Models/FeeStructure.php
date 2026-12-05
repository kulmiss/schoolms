<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Academic\Models\SchoolClass;
use Modules\Fees\Database\Factories\FeeStructureFactory;

/**
 * The plan of one fee type for one class in one year, split into instalments.
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property int $class_id
 * @property int $fee_type_id
 * @property-read FeeType|null $feeType
 * @property-read SchoolClass|null $schoolClass
 * @property-read Collection<int, FeeInstalment> $instalments
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FeeStructureFactory::class)]
class FeeStructure extends Model
{
    /** @use HasFactory<FeeStructureFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'academic_year_id', 'class_id', 'fee_type_id'];

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class)->withTrashed();
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withTrashed();
    }

    /**
     * @return HasMany<FeeInstalment, $this>
     */
    public function instalments(): HasMany
    {
        return $this->hasMany(FeeInstalment::class)->orderBy('due_on')->orderBy('sort')->orderBy('id');
    }
}
