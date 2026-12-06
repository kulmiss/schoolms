<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A price plan (Free / Basic / Pro). Platform-level.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $sort
 * @property int|null $max_students
 * @property int|null $max_branches
 * @property int|null $max_staff
 * @property int|null $storage_mb
 * @property bool $is_active
 * @property int|null $price_a monthly price in US cents, region A (null = not for sale)
 * @property int|null $price_b
 * @property int|null $price_c
 * @property int|null $pack_a monthly price of one extra 500-student pack, region A (null = no packs)
 * @property int|null $pack_b
 * @property int|null $pack_c
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    public const FREE = 'free';

    public const PRICES = ['price_a', 'price_b', 'price_c', 'pack_a', 'pack_b', 'pack_c'];

    protected $fillable = ['key', 'name', 'sort', 'max_students', 'max_branches', 'max_staff', 'storage_mb', 'is_active',
        'price_a', 'price_b', 'price_c', 'pack_a', 'pack_b', 'pack_c'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'max_students' => 'integer',
            'max_branches' => 'integer',
            'max_staff' => 'integer',
            'storage_mb' => 'integer',
            'is_active' => 'boolean',
            'price_a' => 'integer',
            'price_b' => 'integer',
            'price_c' => 'integer',
            'pack_a' => 'integer',
            'pack_b' => 'integer',
            'pack_c' => 'integer',
        ];
    }

    /** Monthly price in US cents for a price region (A, B or C); null = not for sale there. */
    public function monthlyPrice(string $region): ?int
    {
        return $this->getAttribute('price_'.strtolower($region));
    }

    /** Monthly price of one extra 500-student pack; null = this plan has no packs there. */
    public function packPrice(string $region): ?int
    {
        return $this->getAttribute('pack_'.strtolower($region));
    }
}
