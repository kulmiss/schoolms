<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\School;
use App\Tenancy\CrossSchoolWrite;
use App\Tenancy\CurrentSchool;
use App\Tenancy\MissingSchoolContext;
use App\Tenancy\SchoolScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every school-owned model uses this trait. It:
 * - adds the school scope to every query (fail-closed),
 * - fills school_id from the current school on create,
 * - refuses to create rows for another school,
 * - refuses to move a row to another school.
 *
 * Each model must ALSO declare #[UseEloquentBuilder(SchoolBuilder::class)]
 * (checked by SchoolIsolationTest).
 *
 * @property int $school_id
 * @property-read School|null $school
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(static function (Model $model): void {
            $context = app(CurrentSchool::class);
            $given = $model->getAttribute('school_id');

            if ($context->isBypassed()) {
                if ($given === null) {
                    throw new MissingSchoolContext;
                }

                return;
            }

            $current = $context->idOrFail();

            if ($given === null) {
                $model->setAttribute('school_id', $current);

                return;
            }

            if ((int) $given !== $current) {
                throw new CrossSchoolWrite;
            }
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('school_id')) {
                throw new CrossSchoolWrite;
            }
        });
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
