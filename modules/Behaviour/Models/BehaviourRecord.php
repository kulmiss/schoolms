<?php

declare(strict_types=1);

namespace Modules\Behaviour\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Behaviour\Database\Factories\BehaviourRecordFactory;
use Modules\Students\Models\Student;

/**
 * One incident or merit of one student (D145–D147).
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $category_id
 * @property string $kind
 * @property Carbon $happened_on
 * @property string|null $details
 * @property string|null $staff_note
 * @property bool $shared
 * @property bool $tell_parents
 * @property Carbon|null $told_at
 * @property int|null $recorded_by
 * @property-read BehaviourCategory|null $category
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(BehaviourRecordFactory::class)]
class BehaviourRecord extends Model implements RecyclableModel
{
    /** @use HasFactory<BehaviourRecordFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'behaviour_records';

    protected $fillable = ['school_id', 'student_id', 'category_id', 'kind', 'happened_on', 'details', 'staff_note', 'shared', 'tell_parents',
        'told_at', 'recorded_by'];

    protected function casts(): array
    {
        return ['happened_on' => DateOnly::class, 'shared' => 'boolean', 'tell_parents' => 'boolean', 'told_at' => 'datetime'];
    }

    public function activityLabel(): ?string
    {
        return $this->category?->name;
    }

    /** @return BelongsTo<BehaviourCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BehaviourCategory::class, 'category_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
