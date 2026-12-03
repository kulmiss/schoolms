<?php

declare(strict_types=1);

namespace Modules\Messages\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Messages\Database\Factories\ConversationMessageFactory;

/**
 * One message in a conversation. Never edited.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property string $body
 * @property Carbon|null $alert_due_at
 * @property Carbon|null $alerted_at
 * @property Carbon $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ConversationMessageFactory::class)]
class ConversationMessage extends Model
{
    /** @use HasFactory<ConversationMessageFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'conversation_id', 'user_id', 'body', 'alert_due_at', 'alerted_at'];

    protected function casts(): array
    {
        return ['alert_due_at' => 'datetime', 'alerted_at' => 'datetime'];
    }
}
