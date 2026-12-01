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
use Modules\Timetable\Database\Factories\TimetableSettingFactory;

/**
 * School-wide limits for teachers.
 *
 * @property int $id
 * @property int $teacher_max_per_day
 * @property int $teacher_max_per_week
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(TimetableSettingFactory::class)]
class TimetableSetting extends Model
{
    /** @use HasFactory<TimetableSettingFactory> */
    use BelongsToSchool, HasFactory, RecordsActivity;

    protected $table = 'timetable_settings';

    protected $fillable = ['school_id', 'teacher_max_per_day', 'teacher_max_per_week'];

    protected function casts(): array
    {
        return ['teacher_max_per_day' => 'integer', 'teacher_max_per_week' => 'integer'];
    }
}
