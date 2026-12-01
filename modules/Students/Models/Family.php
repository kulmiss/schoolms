<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Students\Database\Factories\FamilyFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property-read Collection<int, Student> $students
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(FamilyFactory::class)]
class Family extends Model
{
    /** @use HasFactory<FamilyFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    protected $fillable = ['school_id', 'name'];

    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }
}
