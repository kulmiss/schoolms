<?php

declare(strict_types=1);

namespace Modules\Timetable\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Timetable\Database\Factories\SubjectRuleFactory;

/**
 * Double lessons a week for a subject in a class.
 *
 * @property int $id
 * @property int $class_id
 * @property int $subject_id
 * @property int $doubles
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SubjectRuleFactory::class)]
class SubjectRule extends Model
{
    /** @use HasFactory<SubjectRuleFactory> */
    use BelongsToSchool, HasFactory, RecordsActivity;

    protected $table = 'timetable_subject_rules';

    protected $fillable = ['school_id', 'class_id', 'subject_id', 'doubles'];

    protected function casts(): array
    {
        return ['doubles' => 'integer'];
    }
}
