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
use Modules\Fees\Database\Factories\RefundFactory;
use Modules\Students\Models\Student;

/**
 * Money given back: credit the owner agreed to return, or extra money the owner refused (D92).
 * Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property string $kind credit|advance
 * @property int|null $payment_id
 * @property int $amount minor units
 * @property string $reason
 * @property string $status waiting|approved|refused|paid
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $method
 * @property string|null $reference
 * @property Carbon|null $paid_on
 * @property int|null $paid_by
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(RefundFactory::class)]
class Refund extends Model
{
    /** @use HasFactory<RefundFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'student_id', 'kind', 'payment_id', 'amount', 'reason', 'status', 'requested_by', 'decided_by',
        'decided_at', 'method', 'reference', 'paid_on', 'paid_by'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'decided_at' => 'datetime', 'paid_on' => 'date'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
