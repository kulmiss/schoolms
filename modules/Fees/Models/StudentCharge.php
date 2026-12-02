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
use Modules\Fees\Database\Factories\StudentChargeFactory;
use Modules\Students\Models\Student;

/**
 * What one student owes for one thing (money record: never deleted, only cancelled).
 * Still to pay = amount − discount − paid.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $fee_type_id
 * @property int|null $fee_instalment_id
 * @property int|null $late_for_charge_id the charge this late fee was added for
 * @property string $description
 * @property int $amount minor units
 * @property int $paid minor units
 * @property int $discount minor units
 * @property Carbon $due_on
 * @property Carbon $original_due_on
 * @property int|null $created_by
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property-read Student|null $student
 * @property-read FeeType|null $feeType
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentChargeFactory::class)]
class StudentCharge extends Model
{
    /** @use HasFactory<StudentChargeFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'student_id', 'academic_year_id', 'fee_type_id', 'fee_instalment_id', 'late_for_charge_id', 'description', 'amount',
        'paid', 'discount', 'due_on', 'original_due_on', 'created_by', 'cancelled_at', 'cancelled_by', 'cancel_reason'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid' => 'integer', 'discount' => 'integer', 'due_on' => 'date', 'original_due_on' => 'date',
            'cancelled_at' => 'datetime'];
    }

    public function balance(): int
    {
        return $this->cancelled_at === null ? $this->amount - $this->discount - $this->paid : 0;
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<FeeType, $this>
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class)->withTrashed();
    }
}
