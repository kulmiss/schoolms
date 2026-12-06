<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Fees\Database\Factories\CreditEntryFactory;

/**
 * One line of a student's credit book (append-only). The balance is the sum of the amounts.
 *
 * @property int $id
 * @property int $student_id
 * @property string $kind advance|opening|used|refund|void|returned
 * @property int $amount minor units, + adds credit, − takes it
 * @property int|null $payment_id
 * @property int|null $student_charge_id
 * @property int|null $refund_id
 * @property int|null $created_by
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(CreditEntryFactory::class)]
class CreditEntry extends Model
{
    /** @use HasFactory<CreditEntryFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'student_id', 'kind', 'amount', 'payment_id', 'student_charge_id', 'refund_id', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
