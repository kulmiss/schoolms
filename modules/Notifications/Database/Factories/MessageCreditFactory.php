<?php

declare(strict_types=1);

namespace Modules\Notifications\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Notifications\Models\MessageCredit;

/**
 * @extends Factory<MessageCredit>
 */
class MessageCreditFactory extends Factory
{
    protected $model = MessageCredit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'added', 'change' => 100];
    }
}
