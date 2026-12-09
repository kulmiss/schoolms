<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Fees\Database\Factories\ChargeDiscountFactory;

/**
 * How much one discount (or the sibling rule, discount_id null) took off one charge.
 *
 * @property int $id
 * @property int $student_charge_id
 * @property int|null $discount_id
 * @property int $amount minor units
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ChargeDiscountFactory::class)]
class ChargeDiscount extends Model
{
    /** @use HasFactory<ChargeDiscountFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'student_charge_id', 'discount_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
