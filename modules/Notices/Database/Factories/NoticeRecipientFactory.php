<?php

declare(strict_types=1);

namespace Modules\Notices\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeRecipient;

/**
 * @extends Factory<NoticeRecipient>
 */
class NoticeRecipientFactory extends Factory
{
    protected $model = NoticeRecipient::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['notice_id' => Notice::factory(), 'user_id' => User::factory(), 'as' => 'parent'];
    }
}
