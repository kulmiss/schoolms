<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Exams\Database\Factories\MarkFactory;

/**
 * One student's mark in one exam subject. Q27: "absent" counts as 0, "excused" is left out.
 *
 * @property int $id
 * @property int $mark_sheet_id
 * @property int $exam_subject_id
 * @property int $student_id
 * @property string $state scored|absent|excused
 * @property string|null $score "45.50"
 * @property string|null $word grade picked on a words-only scale
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MarkFactory::class)]
class Mark extends Model
{
    /** @use HasFactory<MarkFactory> */
    use BelongsToSchool, HasFactory;

    public const STATES = ['scored', 'absent', 'excused'];

    protected $fillable = ['school_id', 'mark_sheet_id', 'exam_subject_id', 'student_id', 'state', 'score', 'word'];
}
