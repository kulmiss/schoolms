<?php

declare(strict_types=1);

namespace Modules\Payroll\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Payroll\Database\Factories\PayslipFactory;

/**
 * One person's pay for one month (D156: they see their own once approved).
 *
 * @property int $id
 * @property string $ulid
 * @property int $payroll_run_id
 * @property int $membership_id
 * @property string $name
 * @property string|null $job_title
 * @property int $basic
 * @property int $leave_days
 * @property int $extra_days
 * @property int $missing_checkins
 * @property int $absence_cut
 * @property list<array{name: string, kind: string, amount: int}> $lines
 * @property int $gross
 * @property int $deductions
 * @property int $net
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PayslipFactory::class)]
class Payslip extends Model
{
    /** @use HasFactory<PayslipFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'payslips';

    protected $fillable = ['school_id', 'payroll_run_id', 'membership_id', 'name', 'job_title', 'basic', 'leave_days', 'extra_days', 'missing_checkins', 'absence_cut', 'lines', 'gross', 'deductions', 'net'];

    protected function casts(): array
    {
        return ['basic' => 'integer', 'absence_cut' => 'integer', 'lines' => 'array', 'gross' => 'integer', 'deductions' => 'integer', 'net' => 'integer'];
    }
}
