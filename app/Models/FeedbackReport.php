<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Database\Factories\FeedbackReportFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Feedback or a bug report from someone in a school, to SchoolMS (brief). The optional
 * screenshot is a private school file.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int|null $user_id
 * @property string $kind bug | idea | other
 * @property string $message
 * @property string|null $page
 * @property string|null $user_agent
 * @property int|null $screenshot_file_id
 * @property string $status new | seen | done
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read School|null $school
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class FeedbackReport extends Model
{
    /** @use HasFactory<FeedbackReportFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const KINDS = ['bug', 'idea', 'other'];

    public const STATUSES = ['new', 'seen', 'done'];

    protected $fillable = ['user_id', 'kind', 'message', 'page', 'user_agent', 'screenshot_file_id', 'status'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
