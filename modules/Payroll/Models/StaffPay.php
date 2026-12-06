<?php

declare(strict_types=1);

namespace Modules\Payroll\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Payroll\Database\Factories\StaffPayFactory;

/**
 * A staff member's basic monthly pay.
 *
 * @property int $id
 * @property int $membership_id
 * @property int $basic
 * @property bool $on_payroll
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffPayFactory::class)]
class StaffPay extends Model
{
    /** @use HasFactory<StaffPayFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'staff_pay';

    protected $fillable = ['school_id', 'membership_id', 'basic', 'on_payroll'];

    protected function casts(): array
    {
        return ['basic' => 'integer', 'on_payroll' => 'boolean'];
    }
}
