<?php

declare(strict_types=1);

namespace Modules\Attendance\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Attendance\Database\Factories\AttendanceCardFactory;

/**
 * The QR code of one student or staff member. The code is random: a lost card shows
 * nothing about the person, and a new code makes the old card useless.
 *
 * @property int $id
 * @property string $holder_type student|staff
 * @property int $holder_id student id or membership id
 * @property string $code
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(AttendanceCardFactory::class)]
class AttendanceCard extends Model
{
    /** @use HasFactory<AttendanceCardFactory> */
    use BelongsToSchool, HasFactory;

    /** What the QR image holds: this prefix + the code (other QR codes are ignored). */
    public const PREFIX = 'SMS1:';

    protected $fillable = ['school_id', 'holder_type', 'holder_id', 'code'];

    protected function casts(): array
    {
        return ['holder_id' => 'integer'];
    }
}
