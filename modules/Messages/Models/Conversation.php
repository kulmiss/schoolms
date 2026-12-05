<?php

declare(strict_types=1);

namespace Modules\Messages\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Messages\Database\Factories\ConversationFactory;

/**
 * A conversation between one parent and the office or one teacher (D120, D130).
 *
 * @property int $id
 * @property string $ulid
 * @property string $subject
 * @property int $parent_user_id
 * @property int|null $staff_membership_id
 * @property bool $to_office
 * @property int|null $student_id
 * @property int $started_by
 * @property Carbon $last_message_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ConversationFactory::class)]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'subject', 'parent_user_id', 'staff_membership_id', 'to_office', 'student_id', 'started_by', 'last_message_at'];

    protected function casts(): array
    {
        return ['to_office' => 'boolean', 'last_message_at' => 'datetime'];
    }

    /** @return HasMany<ConversationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }
}
