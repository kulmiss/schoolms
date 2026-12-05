<?php

declare(strict_types=1);

namespace Modules\Notices\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeTarget;

/**
 * @extends Factory<NoticeTarget>
 */
class NoticeTargetFactory extends Factory
{
    protected $model = NoticeTarget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['notice_id' => Notice::factory(), 'kind' => 'school', 'target_id' => null, 'label' => 'Whole school'];
    }
}
