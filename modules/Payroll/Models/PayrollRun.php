<?php

declare(strict_types=1);

namespace Modules\Payroll\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Payroll\Database\Factories\PayrollRunFactory;

/**
 * The payroll of one month (D153): a draft, then approved and locked.
 *
 * @property int $id
 * @property string $ulid
 * @property int $year
 * @property int $month
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property int $working_days
 * @property string $status draft|approved
 * @property int $gross
 * @property int $deductions
 * @property int $net
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PayrollRunFactory::class)]
class PayrollRun extends Model
{
    /** @use HasFactory<PayrollRunFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'payroll_runs';

    protected $fillable = ['school_id', 'year', 'month', 'period_from', 'period_to', 'working_days', 'status', 'gross', 'deductions', 'net', 'approved_at', 'approved_by'];

    protected function casts(): array
    {
        return ['period_from' => DateOnly::class, 'period_to' => DateOnly::class, 'gross' => 'integer', 'deductions' => 'integer', 'net' => 'integer', 'approved_at' => 'datetime'];
    }
}
