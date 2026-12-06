<?php

declare(strict_types=1);

namespace Modules\Portal\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Portal\Database\Factories\ParentRequestFactory;

/**
 * A parent's request to the office: an absence/leave or a letter (D134, D136).
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind absence|letter
 * @property int $student_id
 * @property int $parent_user_id
 * @property Carbon|null $from_on
 * @property Carbon|null $to_on
 * @property string $reason
 * @property int|null $template_id
 * @property string $status waiting|approved|refused
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property int|null $certificate_issue_id
 * @property Carbon $created_at
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(ParentRequestFactory::class)]
class ParentRequest extends Model
{
    /** @use HasFactory<ParentRequestFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    public const KINDS = ['absence', 'letter'];

    protected $fillable = ['school_id', 'kind', 'student_id', 'parent_user_id', 'from_on', 'to_on', 'reason', 'template_id', 'status', 'decided_by',
        'decided_at', 'decision_note', 'certificate_issue_id'];

    protected function casts(): array
    {
        return ['from_on' => DateOnly::class, 'to_on' => DateOnly::class, 'decided_at' => 'datetime'];
    }
}
