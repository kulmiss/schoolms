<?php

declare(strict_types=1);

namespace Modules\Portal\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Portal\Models\ParentRequest;
use Modules\Students\Models\Student;

/**
 * @extends Factory<ParentRequest>
 */
class ParentRequestFactory extends Factory
{
    protected $model = ParentRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'absence', 'student_id' => Student::factory(), 'parent_user_id' => User::factory(), 'from_on' => '2026-10-21',
            'to_on' => '2026-10-21', 'reason' => 'Doctor', 'status' => 'waiting'];
    }
}
