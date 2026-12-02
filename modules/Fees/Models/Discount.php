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
use Modules\Fees\Database\Factories\DiscountFactory;
use Modules\Students\Models\Student;

/**
 * A discount or scholarship for one student in one school year (D102–D107). Ended, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $academic_year_id
 * @property string $name
 * @property string $kind percent|fixed
 * @property int $value hundredths of a percent, or minor units
 * @property list<int> $fee_type_ids
 * @property string $reason
 * @property int|null $given_by
 * @property Carbon|null $ended_at
 * @property int|null $ended_by
 * @property string|null $end_reason
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(DiscountFactory::class)]
class Discount extends Model
{
    /** @use HasFactory<DiscountFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const KINDS = ['percent', 'fixed'];

    protected $fillable = ['school_id', 'student_id', 'academic_year_id', 'name', 'kind', 'value', 'fee_type_ids', 'reason', 'given_by',
        'ended_at', 'ended_by', 'end_reason'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'fee_type_ids' => 'array', 'ended_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
