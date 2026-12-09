<?php

declare(strict_types=1);

namespace Modules\Fees\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Fees\Database\Factories\SiblingRuleFactory;

/**
 * The school's sibling discount (D93, D104): set once by the owner, then applied by itself.
 *
 * @property int $id
 * @property int $second_bp hundredths of a percent
 * @property int $third_bp
 * @property int $fourth_bp
 * @property list<int> $fee_type_ids
 * @property int|null $set_by
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SiblingRuleFactory::class)]
class SiblingRule extends Model
{
    /** @use HasFactory<SiblingRuleFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'second_bp', 'third_bp', 'fourth_bp', 'fee_type_ids', 'set_by'];

    protected function casts(): array
    {
        return ['second_bp' => 'integer', 'third_bp' => 'integer', 'fourth_bp' => 'integer', 'fee_type_ids' => 'array'];
    }

    /** The discount for the child at this place (1 = oldest, pays full). */
    public function percentFor(int $place): int
    {
        return match (true) {
            $place <= 1 => 0,
            $place === 2 => $this->second_bp,
            $place === 3 => $this->third_bp,
            default => $this->fourth_bp,
        };
    }
}
