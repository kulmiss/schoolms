<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fees\Database\Factories\PaymentAllocationFactory;

/**
 * How much of a payment went to one charge.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $student_charge_id
 * @property int $amount minor units
 * @property-read StudentCharge|null $charge
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PaymentAllocationFactory::class)]
class PaymentAllocation extends Model
{
    /** @use HasFactory<PaymentAllocationFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'payment_id', 'student_charge_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /**
     * @return BelongsTo<StudentCharge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(StudentCharge::class, 'student_charge_id');
    }
}
