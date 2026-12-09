<?php

declare(strict_types=1);

namespace Modules\Behaviour\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Behaviour\Database\Factories\BehaviourCategoryFactory;

/**
 * A kind of incident or merit the school uses (D148). Hidden, not deleted, so old records keep it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind
 * @property string $name
 * @property bool $active
 * @property int $position
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(BehaviourCategoryFactory::class)]
class BehaviourCategory extends Model
{
    /** @use HasFactory<BehaviourCategoryFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'behaviour_categories';

    protected $fillable = ['school_id', 'kind', 'name', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
