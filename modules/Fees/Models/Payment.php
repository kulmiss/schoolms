<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Branch;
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
use Illuminate\Support\Carbon;
use Modules\Fees\Database\Factories\PaymentFactory;
use Modules\Students\Models\Student;

/**
 * Money received for a student, with its receipt number. Never edited or deleted; voided with
 * a reason instead (money record).
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int|null $branch_id
 * @property string $receipt_no
 * @property int $amount minor units
 * @property int $balance_after minor units
 * @property int $advance minor units above what was owed
 * @property string|null $advance_status waiting|approved|refused
 * @property int|null $advance_decided_by
 * @property Carbon|null $advance_decided_at
 * @property string $method cash|bank|mobile
 * @property string|null $reference
 * @property Carbon $paid_on
 * @property int|null $received_by
 * @property string|null $note
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 * @property-read Branch|null $branch
 * @property-read Collection<int, PaymentAllocation> $allocations
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PaymentFactory::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const METHODS = ['cash', 'bank', 'mobile'];

    protected $fillable = ['school_id', 'student_id', 'branch_id', 'receipt_no', 'amount', 'balance_after', 'advance', 'advance_status', 'advance_decided_by', 'advance_decided_at', 'method', 'reference', 'paid_on', 'received_by', 'note',
        'voided_at', 'voided_by', 'void_reason'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'balance_after' => 'integer', 'advance' => 'integer', 'advance_decided_at' => 'datetime', 'paid_on' => 'date', 'voided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }
}
