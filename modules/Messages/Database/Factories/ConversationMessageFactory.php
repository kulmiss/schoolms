<?php

declare(strict_types=1);

namespace Modules\Messages\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Messages\Models\Conversation;
use Modules\Messages\Models\ConversationMessage;

/**
 * @extends Factory<ConversationMessage>
 */
class ConversationMessageFactory extends Factory
{
    protected $model = ConversationMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['conversation_id' => Conversation::factory(), 'user_id' => User::factory(), 'body' => 'Hello'];
    }
}
