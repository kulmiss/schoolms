<?php

declare(strict_types=1);

namespace Modules\Notifications\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notifications\Models\MessageProvider;

/**
 * @extends Factory<MessageProvider>
 */
class MessageProviderFactory extends Factory
{
    protected $model = MessageProvider::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['provider' => 'twilio', 'account_sid' => 'AC'.str_repeat('0', 32), 'auth_token' => 'test-token', 'sms_from' => '+15005550006'];
    }
}
