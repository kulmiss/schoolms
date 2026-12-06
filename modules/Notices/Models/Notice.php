<?php

declare(strict_types=1);

namespace Modules\Notices\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Notices\Database\Factories\NoticeFactory;

/**
 * A school notice: sent once, to the people saved in its recipients, with read receipts (D126–D129).
 *
 * @property int $id
 * @property string $ulid
 * @property string $title
 * @property string $body
 * @property bool $to_parents
 * @property bool $to_students
 * @property bool $to_staff
 * @property int|null $stored_file_id
 * @property int|null $sent_by
 * @property Carbon $sent_at
 * @property int $recipients
 * @property Carbon|null $reminded_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NoticeFactory::class)]
class Notice extends Model
{
    /** @use HasFactory<NoticeFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'title', 'body', 'to_parents', 'to_students', 'to_staff', 'stored_file_id', 'sent_by', 'sent_at', 'recipients', 'reminded_at'];

    protected function casts(): array
    {
        return ['to_parents' => 'boolean', 'to_students' => 'boolean', 'to_staff' => 'boolean', 'sent_at' => 'datetime', 'reminded_at' => 'datetime', 'recipients' => 'integer'];
    }

    /** @return HasMany<NoticeTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(NoticeTarget::class);
    }
}
