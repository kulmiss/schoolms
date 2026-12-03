<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Payroll\Models\PayrollRun;
use Modules\Payroll\Models\Payslip;

/**
 * @extends Factory<Payslip>
 */
class PayslipFactory extends Factory
{
    protected $model = Payslip::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['payroll_run_id' => PayrollRun::factory(), 'membership_id' => Membership::factory(), 'name' => 'Tom Teacher', 'basic' => 5000000, 'leave_days' => 0, 'absence_cut' => 0, 'lines' => [], 'gross' => 5000000, 'deductions' => 0, 'net' => 5000000];
    }
}
