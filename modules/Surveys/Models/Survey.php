<?php

declare(strict_types=1);

namespace Modules\Surveys\Models;

use App\Casts\DateOnly;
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
use Illuminate\Support\Carbon;
use Modules\Surveys\Database\Factories\SurveyFactory;

/**
 * A survey for parents (D149–D152).
 *
 * @property int $id
 * @property string $ulid
 * @property string $title
 * @property string|null $intro
 * @property bool $anonymous
 * @property Carbon $closes_on
 * @property Carbon|null $sent_at
 * @property int|null $created_by
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SurveyFactory::class)]
class Survey extends Model implements RecyclableModel
{
    /** @use HasFactory<SurveyFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'surveys';

    protected $fillable = ['school_id', 'title', 'intro', 'anonymous', 'closes_on', 'sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['anonymous' => 'boolean', 'closes_on' => DateOnly::class, 'sent_at' => 'datetime'];
    }

    public function activityLabel(): ?string
    {
        return $this->title;
    }
}
