<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Notifications\Database\Factories\MessageCreditFactory;

/**
 * A line in a school's SMS/WhatsApp credit book (D119). Never edited or deleted.
 *
 * @property int $id
 * @property string $kind added|used|returned
 * @property int $change
 * @property int|null $notification_delivery_id
 * @property string|null $note
 * @property int|null $added_by
 * @property Carbon|null $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MessageCreditFactory::class)]
class MessageCredit extends Model
{
    /** @use HasFactory<MessageCreditFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'kind', 'change', 'notification_delivery_id', 'note', 'added_by'];

    protected function casts(): array
    {
        return ['change' => 'integer'];
    }
}
