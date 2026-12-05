<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Exams\Database\Factories\GradingScaleClassFactory;

/**
 * The grading scale a class uses (classes without one use the built-in default for their level).
 *
 * @property int $id
 * @property int $class_id
 * @property int $grading_scale_id
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(GradingScaleClassFactory::class)]
class GradingScaleClass extends Model
{
    /** @use HasFactory<GradingScaleClassFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'grading_scale_classes';

    protected $fillable = ['school_id', 'class_id', 'grading_scale_id'];
}
