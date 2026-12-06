<?php

declare(strict_types=1);

namespace Modules\Notices\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Notices\Database\Factories\NoticeTargetFactory;

/**
 * Who a notice was sent to, as chosen by the sender (school, class, section, group, parent, staff).
 *
 * @property int $id
 * @property int $notice_id
 * @property string $kind
 * @property int|null $target_id
 * @property string $label
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NoticeTargetFactory::class)]
class NoticeTarget extends Model
{
    /** @use HasFactory<NoticeTargetFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'notice_id', 'kind', 'target_id', 'label'];
}
