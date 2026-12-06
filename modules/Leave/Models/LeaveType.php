<?php

declare(strict_types=1);

namespace Modules\Leave\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Leave\Database\Factories\LeaveTypeFactory;

/**
 * A kind of leave the school gives (D157). Hidden, not deleted, so old requests keep it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property int|null $days_per_year
 * @property bool $paid
 * @property bool $active
 * @property int $position
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(LeaveTypeFactory::class)]
class LeaveType extends Model
{
    /** @use HasFactory<LeaveTypeFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'name', 'days_per_year', 'paid', 'active', 'position'];

    protected function casts(): array
    {
        return ['paid' => 'boolean', 'active' => 'boolean'];
    }
}
