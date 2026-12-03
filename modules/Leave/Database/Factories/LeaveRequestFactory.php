<?php

declare(strict_types=1);

namespace Modules\Leave\Database\Factories;

use App\Models\Membership;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Academic\Models\AcademicYear;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    protected $model = LeaveRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['membership_id' => Membership::factory(), 'leave_type_id' => LeaveType::factory(), 'academic_year_id' => AcademicYear::factory(),
            'starts_on' => '2026-10-20', 'ends_on' => '2026-10-21', 'days' => 2, 'status' => LeaveRequest::PENDING];
    }
}
