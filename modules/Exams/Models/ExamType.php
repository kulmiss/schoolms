<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Exams\Database\Factories\ExamTypeFactory;

/**
 * A kind of exam, e.g. "CAT" or "End of term".
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property int $sort
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ExamTypeFactory::class)]
class ExamType extends Model
{
    /** @use HasFactory<ExamTypeFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'name', 'code', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }
}
