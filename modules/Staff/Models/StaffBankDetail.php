<?php

declare(strict_types=1);

namespace Modules\Staff\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Staff\Database\Factories\StaffBankDetailFactory;

/**
 * Bank details of a staff member. Every value is encrypted in the database and
 * changes are logged by name only.
 *
 * @property int $id
 * @property int $staff_profile_id
 * @property string|null $bank_name
 * @property string|null $branch_name
 * @property string|null $account_name
 * @property string|null $account_number
 * @property string|null $mobile_money
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffBankDetailFactory::class)]
class StaffBankDetail extends Model
{
    /** @use HasFactory<StaffBankDetailFactory> */
    use BelongsToSchool, HasFactory;

    public const FIELDS = ['bank_name', 'branch_name', 'account_name', 'account_number', 'mobile_money'];

    protected $fillable = ['school_id', 'staff_profile_id', 'bank_name', 'branch_name', 'account_name', 'account_number', 'mobile_money'];

    protected function casts(): array
    {
        return array_fill_keys(self::FIELDS, 'encrypted');
    }
}
