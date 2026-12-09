<?php

declare(strict_types=1);

namespace Modules\Notices\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Notices\Database\Factories\NoticeGroupFactory;

/**
 * A named list of students and staff that notices can go to (D127).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NoticeGroupFactory::class)]
class NoticeGroup extends Model
{
    /** @use HasFactory<NoticeGroupFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'name'];

    /** @return HasMany<NoticeGroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(NoticeGroupMember::class);
    }
}
