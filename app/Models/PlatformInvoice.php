<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\PlatformInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Our invoice to a school for its plan (D164), in USD. Tagged with the school, so the school
 * owner only ever sees the school's own invoices; Super Admin reads them in a platform bypass.
 * Never deleted: an unpaid one can be voided with a reason.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $number
 * @property int $plan_id
 * @property string $plan_name
 * @property string $region
 * @property string $period
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int $packs
 * @property list<array{label: string, quantity: int, unit: int, amount: int}> $lines
 * @property int $subtotal
 * @property int $tax_rate
 * @property string|null $tax_name
 * @property int $tax
 * @property int $total
 * @property string $currency
 * @property array<string, string> $seller
 * @property array<string, string> $buyer
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property string $status
 * @property Carbon|null $paid_on
 * @property string|null $paid_method
 * @property string|null $paid_reference
 * @property string|null $receipt_number
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property int|null $issued_by
 * @property-read Plan|null $plan
 * @property-read School|null $school
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class PlatformInvoice extends Model
{
    /** @use HasFactory<PlatformInvoiceFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const UNPAID = 'unpaid';

    public const PAID = 'paid';

    public const VOID = 'void';

    public const METHODS = ['bank', 'mobile', 'card', 'cash', 'other'];

    protected $fillable = [
        'school_id', 'number', 'plan_id', 'plan_name', 'region', 'period', 'starts_on', 'ends_on', 'packs', 'lines',
        'subtotal', 'tax_rate', 'tax_name', 'tax', 'total', 'currency', 'seller', 'buyer', 'issued_on', 'due_on',
        'status', 'paid_on', 'paid_method', 'paid_reference', 'receipt_number', 'voided_at', 'void_reason', 'issued_by',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new LogicException('Invoices are never deleted; void them instead.');
        });
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date',
            'voided_at' => 'datetime', 'packs' => 'integer', 'lines' => 'array', 'subtotal' => 'integer',
            'tax_rate' => 'integer', 'tax' => 'integer', 'total' => 'integer', 'seller' => 'array', 'buyer' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
