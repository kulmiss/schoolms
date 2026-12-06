<?php

declare(strict_types=1);

namespace Modules\Notices\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Notices\Database\Factories\NoticeGroupMemberFactory;

/**
 * A student or a staff member in a notice group.
 *
 * @property int $id
 * @property int $notice_group_id
 * @property int|null $student_id
 * @property int|null $membership_id
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(NoticeGroupMemberFactory::class)]
class NoticeGroupMember extends Model
{
    /** @use HasFactory<NoticeGroupMemberFactory> */
    use BelongsToSchool, HasFactory;

    protected $fillable = ['school_id', 'notice_group_id', 'student_id', 'membership_id'];
}
