<?php

declare(strict_types=1);

namespace Modules\Notices\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Notices\Database\Factories\NoticeRecipientFactory;

/**
 * One person a notice reached, and when they read it.
 *
 * @property int $id
 * @property int $notice_id
 * @property int $user_id
 * @property string $as
 * @property Carbon|null $read_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NoticeRecipientFactory::class)]
class NoticeRecipient extends Model
{
    /** @use HasFactory<NoticeRecipientFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'notice_id', 'user_id', 'as', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
