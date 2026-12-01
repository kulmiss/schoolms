<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Sequence;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free counters per school. next() must run inside the caller's transaction, so a
 * number is only used up when the row that uses it is saved (a failed save rolls it back).
 */
final class Sequences
{
    /** Callers wrap the save in DB::transaction(..., Sequences::RETRIES): a deadlock is retried. */
    public const RETRIES = 3;

    public function next(string $name): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Sequences::next() must run inside a transaction.');
        }

        // Lock the counter: two people can never get the same number. The row is created only
        // the first time (a race there can deadlock: callers retry the transaction, see RETRIES).
        $row = Sequence::query()->where('name', $name)->lockForUpdate()->first();

        if ($row === null) {
            Sequence::query()->insertOrIgnore([['name' => $name, 'value' => 0, 'created_at' => now(), 'updated_at' => now()]]);
            $row = Sequence::query()->where('name', $name)->lockForUpdate()->firstOrFail();
        }

        $row->value++;
        $row->save();

        return $row->value;
    }

    /** The last number given out (0 = none yet). */
    public function current(string $name): int
    {
        return (int) (Sequence::query()->where('name', $name)->value('value') ?? 0);
    }
}
