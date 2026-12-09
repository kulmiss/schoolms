<?php

declare(strict_types=1);

namespace Modules\Notices\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notices\Models\NoticeGroup;
use Modules\Notices\Models\NoticeGroupMember;
use Modules\Students\Models\Student;

/**
 * @extends Factory<NoticeGroupMember>
 */
class NoticeGroupMemberFactory extends Factory
{
    protected $model = NoticeGroupMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['notice_group_id' => NoticeGroup::factory(), 'student_id' => Student::factory(), 'membership_id' => null];
    }
}
