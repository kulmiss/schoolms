<?php

declare(strict_types=1);

namespace App\Billing;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-free platform counters (invoice and receipt numbers). Like App\Support\Sequences, but for
 * the whole platform: next() must run inside the caller's transaction.
 */
final class PlatformCounters
{
    public function next(string $name): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('PlatformCounters::next() must run inside a transaction.');
        }

        $row = DB::table('platform_counters')->where('name', $name)->lockForUpdate()->first();

        if ($row === null) {
            DB::table('platform_counters')->insertOrIgnore([['name' => $name, 'value' => 0, 'created_at' => now(), 'updated_at' => now()]]);
            $row = DB::table('platform_counters')->where('name', $name)->lockForUpdate()->first() ?? throw new LogicException('Counter row missing.');
        }

        $value = (int) $row->value + 1;
        DB::table('platform_counters')->where('name', $name)->update(['value' => $value, 'updated_at' => now()]);

        return $value;
    }
}
