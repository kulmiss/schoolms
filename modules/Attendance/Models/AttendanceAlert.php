<?php

declare(strict_types=1);

namespace Modules\Attendance\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Attendance\Database\Factories\AttendanceAlertFactory;

/**
 * "Your child was absent / late today", waiting to be sent to the parents (Phase 6, D73).
 *
 * @property int $id
 * @property int $attendance_record_id
 * @property int $student_id
 * @property string $kind absent|late
 * @property Carbon $on_date
 * @property Carbon|null $sent_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(AttendanceAlertFactory::class)]
class AttendanceAlert extends Model
{
    /** @use HasFactory<AttendanceAlertFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'attendance_record_id', 'student_id', 'kind', 'on_date', 'sent_at'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class, 'sent_at' => 'datetime'];
    }
}
