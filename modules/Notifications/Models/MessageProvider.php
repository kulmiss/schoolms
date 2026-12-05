<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Notifications\Database\Factories\MessageProviderFactory;

/**
 * The school's own Twilio account (D119): then no platform credits are used. The token is
 * encrypted and never sent back to the screen.
 *
 * @property int $id
 * @property string $provider
 * @property string $account_sid
 * @property string $auth_token
 * @property string|null $sms_from
 * @property string|null $whatsapp_from
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(MessageProviderFactory::class)]
class MessageProvider extends Model
{
    /** @use HasFactory<MessageProviderFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'provider', 'account_sid', 'auth_token', 'sms_from', 'whatsapp_from'];

    protected $hidden = ['auth_token'];

    protected function casts(): array
    {
        return ['auth_token' => 'encrypted'];
    }
}
