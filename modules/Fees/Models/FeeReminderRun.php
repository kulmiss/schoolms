<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Fees\Database\Factories\FeeReminderRunFactory;

/**
 * A day whose fee reminders were sent to parents (once per school and day).
 *
 * @property int $id
 * @property Carbon $day
 * @property int $students
 * @property int $parents
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FeeReminderRunFactory::class)]
class FeeReminderRun extends Model
{
    /** @use HasFactory<FeeReminderRunFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'day', 'students', 'parents'];

    protected function casts(): array
    {
        return ['day' => DateOnly::class, 'students' => 'integer', 'parents' => 'integer'];
    }
}
