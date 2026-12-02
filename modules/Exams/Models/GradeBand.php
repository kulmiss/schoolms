<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Exams\Database\Factories\GradeBandFactory;

/**
 * One band of a grading scale, e.g. "A" from 80%, or "Excellent" (words scales have no percent).
 *
 * @property int $id
 * @property int $grading_scale_id
 * @property string $label
 * @property string|null $remark
 * @property string|null $min_percent "80.00" (marks scales) or null
 * @property string|null $points
 * @property bool $is_pass
 * @property int $sort
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(GradeBandFactory::class)]
class GradeBand extends Model
{
    /** @use HasFactory<GradeBandFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'grading_scale_id', 'label', 'remark', 'min_percent', 'points', 'is_pass', 'sort'];

    protected function casts(): array
    {
        return ['is_pass' => 'boolean', 'sort' => 'integer'];
    }

    /**
     * @return BelongsTo<GradingScale, $this>
     */
    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }
}
