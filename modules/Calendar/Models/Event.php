<?php

declare(strict_types=1);

namespace Modules\Calendar\Models;

use App\Casts\DateOnly;
use App\Models\Branch;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Calendar\Database\Factories\EventFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $title
 * @property string|null $description
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $starts_at
 * @property string|null $ends_at
 * @property string $audience
 * @property int|null $branch_id
 * @property-read Branch|null $branch
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(EventFactory::class)]
class Event extends Model implements RecyclableModel
{
    /** @use HasFactory<EventFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const AUDIENCES = ['everyone', 'staff', 'parents', 'students'];

    protected $table = 'events';

    protected $fillable = ['school_id', 'title', 'description', 'starts_on', 'ends_on', 'starts_at', 'ends_at', 'audience', 'branch_id'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class];
    }

    public function activityLabel(): ?string
    {
        return $this->title;
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
