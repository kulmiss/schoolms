<?php

declare(strict_types=1);

namespace Modules\Notices\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notices\Models\Notice;

/**
 * @extends Factory<Notice>
 */
class NoticeFactory extends Factory
{
    protected $model = Notice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['title' => 'Sports day', 'body' => 'Sports day is on Friday.', 'to_parents' => true, 'to_students' => false, 'to_staff' => false,
            'sent_at' => now(), 'recipients' => 0];
    }
}
