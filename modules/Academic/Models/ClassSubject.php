<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Database\Factories\ClassSubjectFactory;

/**
 * A subject taught in a class. Changes are logged as one "class.subjects_changed" row.
 *
 * @property int $id
 * @property int $class_id
 * @property int $subject_id
 * @property bool $is_elective
 * @property int|null $periods_per_week
 * @property-read Subject|null $subject
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ClassSubjectFactory::class)]
class ClassSubject extends Model
{
    /** @use HasFactory<ClassSubjectFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'class_id', 'subject_id', 'is_elective', 'periods_per_week'];

    protected function casts(): array
    {
        return ['is_elective' => 'boolean', 'periods_per_week' => 'integer'];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
