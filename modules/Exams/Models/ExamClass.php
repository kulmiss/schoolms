<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Models\SchoolClass;
use Modules\Exams\Database\Factories\ExamClassFactory;

/**
 * A class that sits an exam.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $class_id
 * @property-read SchoolClass|null $schoolClass
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ExamClassFactory::class)]
class ExamClass extends Model
{
    /** @use HasFactory<ExamClassFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'exam_id', 'class_id'];

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withTrashed();
    }
}
