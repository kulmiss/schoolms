<?php

declare(strict_types=1);

namespace App\Features;

use Illuminate\Database\Eloquent\Model;

/**
 * One ON/OFF row. Platform-level table: rows for a school use scope_id = school id.
 *
 * @property int $id
 * @property SwitchScope $scope
 * @property int $scope_id
 * @property string $key
 * @property bool $enabled
 */
final class FeatureSwitch extends Model
{
    protected $fillable = ['scope', 'scope_id', 'key', 'enabled'];

    protected function casts(): array
    {
        return [
            'scope' => SwitchScope::class,
            'scope_id' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
