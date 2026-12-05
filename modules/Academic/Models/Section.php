<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\Models\Membership;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\SectionFactory;

/**
 * A group of one class, for example "Grade 4 A". Every class has at least one.
 *
 * @property int $id
 * @property string $ulid
 * @property int $class_id
 * @property int|null $branch_id
 * @property string $name
 * @property int|null $capacity
 * @property int|null $class_teacher_id
 * @property-read SchoolClass|null $schoolClass
 * @property-read Branch|null $branch
 * @property-read Membership|null $classTeacher
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SectionFactory::class)]
class Section extends Model implements RecyclableModel
{
    /** @use HasFactory<SectionFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $fillable = ['school_id', 'class_id', 'branch_id', 'name', 'capacity', 'class_teacher_id'];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    /** For example "Grade 4 A". */
    public function label(): string
    {
        return trim(($this->schoolClass === null ? '' : $this->schoolClass->name).' '.$this->name);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'class_teacher_id');
    }

    /** "Grade 4 A": the class name is part of the name people know. */
    public function activityLabel(): ?string
    {
        $class = SchoolClass::query()->withTrashed()->whereKey($this->class_id)->value('name');

        return trim((is_string($class) ? $class.' ' : '').$this->name);
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['class_id'];
    }
}
