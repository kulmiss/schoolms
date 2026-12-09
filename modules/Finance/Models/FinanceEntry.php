<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\StoredFile;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Finance\Database\Factories\FinanceEntryFactory;

/**
 * An expense or other income (D114–D117). Never edited or deleted; voided with a reason.
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind expense|income
 * @property int $category_id
 * @property int $amount minor units
 * @property Carbon $happened_on
 * @property string $method cash|bank|mobile
 * @property string|null $reference
 * @property string|null $party paid to / received from
 * @property string|null $note
 * @property int|null $stored_file_id
 * @property int|null $created_by
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property-read FinanceCategory|null $category
 * @property-read StoredFile|null $file
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FinanceEntryFactory::class)]
class FinanceEntry extends Model
{
    /** @use HasFactory<FinanceEntryFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const METHODS = ['cash', 'bank', 'mobile'];

    protected $fillable = ['school_id', 'kind', 'category_id', 'amount', 'happened_on', 'method', 'reference', 'party', 'note', 'stored_file_id',
        'created_by', 'voided_at', 'voided_by', 'void_reason'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'happened_on' => 'date', 'voided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<FinanceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id')->withTrashed();
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
