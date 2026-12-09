<?php

declare(strict_types=1);

namespace Modules\Staff\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Staff\Models\StaffBankDetail;
use Modules\Staff\Models\StaffProfile;

/**
 * @extends Factory<StaffBankDetail>
 */
class StaffBankDetailFactory extends Factory
{
    protected $model = StaffBankDetail::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['staff_profile_id' => StaffProfile::factory(), 'bank_name' => 'Test Bank', 'account_number' => '000123'];
    }
}
