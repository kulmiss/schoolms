<?php

declare(strict_types=1);

namespace Modules\Exams\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Exams\Database\Factories\ExamTermWeightFactory;

/**
 * How much a term counts in the year result (D80). Terms without one count equally.
 *
 * @property int $id
 * @property int $term_id
 * @property int $weight_bp hundredths of a percent
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ExamTermWeightFactory::class)]
class ExamTermWeight extends Model
{
    /** @use HasFactory<ExamTermWeightFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'term_id', 'weight_bp'];

    protected function casts(): array
    {
        return ['weight_bp' => 'integer'];
    }
}
