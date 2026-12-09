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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Database\Factories\AttendanceRecordFactory;
use Modules\Students\Models\Student;

/**
 * One student's mark in one session. Not logged one by one: the session's log entry
 * says how many were marked what (there are millions of these rows).
 *
 * @property int $id
 * @property int $attendance_session_id
 * @property int $student_id
 * @property int $status_id
 * @property Carbon $on_date
 * @property string|null $note
 * @property-read AttendanceStatus|null $status
 * @property-read Student|null $student
 * @property-read AttendanceSession|null $session
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(AttendanceRecordFactory::class)]
class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'attendance_session_id', 'student_id', 'status_id', 'on_date', 'note'];

    protected function casts(): array
    {
        return ['on_date' => DateOnly::class];
    }

    /**
     * @return BelongsTo<AttendanceStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(AttendanceStatus::class, 'status_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<AttendanceSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }
}
