<?php

declare(strict_types=1);

namespace Modules\Academic\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Academic\Database\Factories\SchoolClassFactory;

/**
 * A class / grade, for example "Grade 4". ("Class" is a reserved word in PHP.)
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $level
 * @property int $sort
 * @property bool $is_sample
 * @property-read Collection<int, Section> $sections
 * @property-read Collection<int, ClassSubject> $classSubjects
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(SchoolClassFactory::class)]
class SchoolClass extends Model implements RecyclableModel
{
    /** @use HasFactory<SchoolClassFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'classes';

    protected $fillable = ['school_id', 'name', 'level', 'sort', 'is_sample'];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'is_sample' => 'boolean'];
    }

    public function activityType(): string
    {
        return 'class';
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'class_id')->orderBy('name');
    }

    /**
     * @return HasMany<ClassSubject, $this>
     */
    public function classSubjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class, 'class_id');
    }
}
