<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\RecordsActivity;
use App\Tenancy\SchoolBuilder;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property mixed $value
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use BelongsToSchool, HasFactory, RecordsActivity;

    protected $fillable = ['school_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public function activityLabel(): ?string
    {
        $key = $this->getAttributes()['key'] ?? null;

        return is_string($key) ? $key : null;
    }

    public function activityAction(string $event): string
    {
        return in_array($event, ['created', 'updated'], true) ? 'setting.changed' : 'setting.'.$event;
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['key'];
    }

    /** Secret settings (passwords, tokens, keys) are logged as "changed" only. */
    protected function activityMasksExtra(string $key): bool
    {
        return $key === 'value' && preg_match('/(password|secret|token|api_key)/', (string) $this->activityLabel()) === 1;
    }
}
