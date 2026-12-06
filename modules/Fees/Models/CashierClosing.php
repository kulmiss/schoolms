<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Membership;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Fees\Database\Factories\CashierClosingFactory;

/**
 * A cashier's closed day (D110–D112): cash expected, cash counted, the difference and its reason.
 * Active while not reopened. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property Carbon $day
 * @property int $receipts
 * @property int $expected_cash minor units, can be below 0
 * @property int $counted_cash
 * @property int $difference counted − expected
 * @property int $bank
 * @property int $mobile
 * @property int $cash_out cash given back that day
 * @property string|null $reason
 * @property Carbon $closed_at
 * @property int|null $reopened_by
 * @property Carbon|null $reopened_at
 * @property string|null $reopen_reason
 * @property-read Membership|null $membership
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(CashierClosingFactory::class)]
class CashierClosing extends Model
{
    /** @use HasFactory<CashierClosingFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'membership_id', 'day', 'receipts', 'expected_cash', 'counted_cash', 'difference', 'bank', 'mobile',
        'cash_out', 'reason', 'closed_at', 'reopened_by', 'reopened_at', 'reopen_reason'];

    protected function casts(): array
    {
        return ['day' => 'date', 'receipts' => 'integer', 'expected_cash' => 'integer', 'counted_cash' => 'integer', 'difference' => 'integer',
            'bank' => 'integer', 'mobile' => 'integer', 'cash_out' => 'integer', 'closed_at' => 'datetime', 'reopened_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
