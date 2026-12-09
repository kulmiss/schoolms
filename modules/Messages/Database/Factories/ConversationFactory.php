<?php

declare(strict_types=1);

namespace Modules\Messages\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messages\Models\Conversation;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['subject' => 'Bus times', 'parent_user_id' => User::factory(), 'staff_membership_id' => null, 'to_office' => true,
            'started_by' => User::factory(), 'last_message_at' => now()];
    }
}
