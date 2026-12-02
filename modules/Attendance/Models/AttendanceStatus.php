<?php

declare(strict_types=1);

namespace Modules\Attendance\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Attendance\Database\Factories\AttendanceStatusFactory;

/**
 * A mark a teacher can give. Built-in ones (present, absent, late, excused) have a key and
 * cannot be removed; the school's own ones (key null) say what they count as.
 *
 * @property int $id
 * @property string $ulid
 * @property string|null $key
 * @property string $name
 * @property string $code
 * @property string $color
 * @property string $counts_as present|absent|late|excused
 * @property int $sort
 * @property bool $is_active
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(AttendanceStatusFactory::class)]
class AttendanceStatus extends Model
{
    /** @use HasFactory<AttendanceStatusFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    public const KINDS = ['present', 'absent', 'late', 'excused'];

    public const COLORS = ['green', 'red', 'amber', 'blue', 'gray', 'purple'];

    protected $fillable = ['school_id', 'key', 'name', 'code', 'color', 'counts_as', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'is_active' => 'boolean'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }

    public function isBuiltIn(): bool
    {
        return $this->key !== null;
    }
}
