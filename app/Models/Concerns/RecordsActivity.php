<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Activity\ActivityLog;
use App\Casts\DateOnly;
use App\Models\School;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes an activity row when the model is created, changed, archived, restored or deleted.
 *
 * Never logged: ids, timestamps, hidden fields and secrets. Contact details (email, phone)
 * are logged as "changed" without their values, because the log can be read by people who
 * may not see contact details.
 */
trait RecordsActivity
{
    /**
     * Never written to the log.
     *
     * @var list<string>
     */
    private const ACTIVITY_SECRET_KEYS = [
        'id', 'school_id', 'ulid', 'created_at', 'updated_at', 'deleted_at', 'deleted_by',
        'password', 'pin_hash', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'token_hash', 'code_hash',
    ];

    /**
     * Logged as "changed" only.
     *
     * @var list<string>
     */
    private const ACTIVITY_MASKED_KEYS = ['email', 'phone'];

    public static function bootRecordsActivity(): void
    {
        static::created(static function (Model $model): void {
            /** @var Model&self $model */
            $model->writeActivity('created', $model->activityValuesForCreate());
        });

        static::updated(static function (Model $model): void {
            /** @var Model&self $model */
            $changes = $model->activityValuesForUpdate();

            if ($changes !== []) {
                $model->writeActivity('updated', $changes);
            }
        });

        static::deleted(static function (Model $model): void {
            /** @var Model&self $model */
            $soft = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting();
            $model->writeActivity($soft ? 'archived' : 'deleted', []);
        });

        if (method_exists(static::class, 'bootSoftDeletes')) {
            static::registerModelEvent('restored', static function (Model $model): void {
                /** @var Model&self $model */
                $model->writeActivity('restored', []);
            });
        }
    }

    /** Short type used in the log, for example "branch". */
    public function activityType(): string
    {
        return Str::snake(class_basename($this));
    }

    /** What people see as the name of the thing, kept even after it is deleted. */
    public function activityLabel(): ?string
    {
        $name = $this->getAttributes()['name'] ?? null;

        return is_string($name) ? $name : null;
    }

    /** For example "branch.created". Models may rename events. */
    public function activityAction(string $event): string
    {
        return $this->activityType().'.'.$event;
    }

    /**
     * Extra fields this model never logs.
     *
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return [];
    }

    /** The school whose log gets the row. Null = the current school. */
    protected function activitySchool(): ?School
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function writeActivity(string $event, array $changes): void
    {
        $id = $this->getAttributes()['ulid'] ?? $this->getKey();

        app(ActivityLog::class)->record(
            $this->activityAction($event),
            ['type' => $this->activityType(), 'id' => $id === null ? null : (string) $id, 'label' => $this->activityLabel()],
            $changes,
            $this->activitySchool(),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function activityValuesForCreate(): array
    {
        $values = [];

        foreach (array_keys($this->getAttributes()) as $key) {
            if ($this->activitySkips($key)) {
                continue;
            }

            $values[$key] = $this->activityMasks($key) ? ['masked' => true] : ['new' => $this->activityValue($key, $this->getAttribute($key))];
        }

        return $values;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function activityValuesForUpdate(): array
    {
        $values = [];

        foreach (array_keys($this->getChanges()) as $key) {
            if ($this->activitySkips($key)) {
                continue;
            }

            $values[$key] = $this->activityMasks($key)
                ? ['masked' => true]
                : ['old' => $this->activityValue($key, $this->getOriginal($key)), 'new' => $this->activityValue($key, $this->getAttribute($key))];
        }

        return $values;
    }

    /** Calendar days are logged as "YYYY-MM-DD", not as a moment in time. */
    private function activityValue(string $key, mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface && ($this->getCasts()[$key] ?? null) === DateOnly::class) {
            return $value->format('Y-m-d');
        }

        return $value;
    }

    private function activitySkips(string $key): bool
    {
        return in_array($key, self::ACTIVITY_SECRET_KEYS, true)
            || in_array($key, $this->getHidden(), true)
            || in_array($key, $this->activityIgnored(), true);
    }

    private function activityMasks(string $key): bool
    {
        return in_array($key, self::ACTIVITY_MASKED_KEYS, true) || $this->activityMasksExtra($key);
    }

    /** Models may hide more values (logged as "changed" only). */
    protected function activityMasksExtra(string $key): bool
    {
        return false;
    }
}
