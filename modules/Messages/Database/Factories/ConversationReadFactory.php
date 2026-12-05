<?php

declare(strict_types=1);

namespace Modules\Messages\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messages\Models\Conversation;
use Modules\Messages\Models\ConversationRead;

/**
 * @extends Factory<ConversationRead>
 */
class ConversationReadFactory extends Factory
{
    protected $model = ConversationRead::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['conversation_id' => Conversation::factory(), 'user_id' => User::factory(), 'last_read_message_id' => 0];
    }
}
