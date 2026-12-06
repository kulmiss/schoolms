<?php

declare(strict_types=1);

namespace Modules\Fraud\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Fraud\Database\Factories\FraudAlertFactory;

/**
 * Something that looked wrong, for the owner (D163).
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind mark_change|deletions|void_after_closing|many_voids
 * @property int|null $user_id
 * @property string $user_name
 * @property string|null $label
 * @property array<string, int|float|string> $details
 * @property Carbon|null $seen_at
 * @property Carbon $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FraudAlertFactory::class)]
class FraudAlert extends Model
{
    /** @use HasFactory<FraudAlertFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const KINDS = ['mark_change', 'deletions', 'void_after_closing', 'many_voids'];

    protected $fillable = ['school_id', 'kind', 'user_id', 'user_name', 'label', 'details', 'seen_at'];

    protected function casts(): array
    {
        return ['details' => 'array', 'seen_at' => 'datetime'];
    }
}
