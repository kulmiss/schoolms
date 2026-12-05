<?php

declare(strict_types=1);

namespace Modules\Payroll\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Payroll\Database\Factories\PayItemFactory;

/**
 * An allowance or a deduction rule of the school (D155).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $kind allowance|deduction
 * @property string $method fixed|basic|gross
 * @property int $value
 * @property int|null $cap
 * @property bool $for_everyone
 * @property bool $active
 * @property int $position
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(PayItemFactory::class)]
class PayItem extends Model
{
    /** @use HasFactory<PayItemFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $table = 'pay_items';

    protected $fillable = ['school_id', 'name', 'kind', 'method', 'value', 'cap', 'for_everyone', 'active', 'position'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'cap' => 'integer', 'for_everyone' => 'boolean', 'active' => 'boolean'];
    }
}
