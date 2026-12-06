<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Exams\Database\Factories\PromotionRunFactory;

/**
 * Moving the students of one year into the next (D81 suggestions, reviewed by the office).
 *
 * @property int $id
 * @property string $ulid
 * @property int $from_year_id
 * @property int $to_year_id
 * @property string $status draft|done
 * @property int|null $created_by
 * @property int|null $done_by
 * @property Carbon|null $done_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PromotionRunFactory::class)]
class PromotionRun extends Model
{
    /** @use HasFactory<PromotionRunFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'from_year_id', 'to_year_id', 'status', 'created_by', 'done_by', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /**
     * @return HasMany<PromotionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PromotionItem::class);
    }
}
