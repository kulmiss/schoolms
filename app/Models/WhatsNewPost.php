<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\WhatsNewPostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A "What's new" post by Super Admin (brief), shown in every school's app. Plain text only.
 *
 * @property int $id
 * @property string $ulid
 * @property string $title
 * @property string $body
 * @property string $audience everyone | staff | owners
 * @property Carbon|null $published_at null = draft
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class WhatsNewPost extends Model
{
    /** @use HasFactory<WhatsNewPostFactory> */
    use HasFactory, HasPublicId;

    public const AUDIENCES = ['everyone', 'staff', 'owners'];

    protected $fillable = ['title', 'body', 'audience', 'published_at', 'created_by'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
