<?php

declare(strict_types=1);

namespace Modules\Payroll\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Payroll\Database\Factories\StaffPayItemFactory;

/**
 * One item of one person: given to them, their own amount, or not for them.
 *
 * @property int $id
 * @property int $staff_pay_id
 * @property int $pay_item_id
 * @property int|null $value
 * @property bool $excluded
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffPayItemFactory::class)]
class StaffPayItem extends Model
{
    /** @use HasFactory<StaffPayItemFactory> */
    use BelongsToSchool, HasFactory;

    protected $table = 'staff_pay_items';

    protected $fillable = ['school_id', 'staff_pay_id', 'pay_item_id', 'value', 'excluded'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'excluded' => 'boolean'];
    }
}
