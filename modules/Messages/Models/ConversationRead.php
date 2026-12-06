<?php

declare(strict_types=1);

namespace Modules\Messages\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Messages\Database\Factories\ConversationReadFactory;

/**
 * The last message a person has seen in a conversation.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property int $last_read_message_id
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ConversationReadFactory::class)]
class ConversationRead extends Model
{
    /** @use HasFactory<ConversationReadFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'conversation_id', 'user_id', 'last_read_message_id'];

    protected function casts(): array
    {
        return ['last_read_message_id' => 'integer'];
    }
}
