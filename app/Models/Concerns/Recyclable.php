<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Soft deletes that also remember who deleted the row (deleted_by).
 * Deleted rows go to the recycle bin (see App\RecycleBin\RecycleBin).
 *
 * @property int|null $deleted_by
 * @property-read User|null $deletedBy
 */
trait Recyclable
{
    use SoftDeletes;

    public static function bootRecyclable(): void
    {
        static::restoring(static function (self $model): void {
            $model->setAttribute('deleted_by', null);
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Same as SoftDeletes::runSoftDelete(), plus deleted_by in the same UPDATE.
     */
    protected function runSoftDelete(): void
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        $time = $this->freshTimestamp();
        $by = Auth::id();

        $columns = [$this->getDeletedAtColumn() => $this->fromDateTime($time), 'deleted_by' => $by];

        $this->{$this->getDeletedAtColumn()} = $time;
        $this->setAttribute('deleted_by', $by);

        if ($this->usesTimestamps() && ! is_null($this->getUpdatedAtColumn())) {
            $this->{$this->getUpdatedAtColumn()} = $time;

            $columns[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($columns);

        $this->syncOriginalAttributes(array_keys($columns));

        $this->fireModelEvent('trashed', false);
    }
}
