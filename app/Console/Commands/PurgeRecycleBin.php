<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\School;
use App\RecycleBin\RecycleBin;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

/**
 * Nightly: deletes for real what has been in the recycle bin for 30 days.
 * Protected types are never touched. Each deletion is written to the school's activity log.
 */
#[Signature('recycle-bin:purge')]
#[Description('Delete for real what has been in the recycle bin for 30 days (never protected records).')]
final class PurgeRecycleBin extends Command
{
    public function handle(RecycleBin $bin, CurrentSchool $context): int
    {
        $before = RecycleBin::purgeBefore();
        $total = 0;

        School::query()->withTrashed()->orderBy('id')->each(function (School $school) use ($bin, $context, $before, &$total): void {
            $context->runAs($school, function () use ($bin, $before, &$total): void {
                foreach ($bin->all() as $type) {
                    if ($type->protected) {
                        continue;
                    }

                    $type->model::query()
                        ->withoutGlobalScope(SoftDeletingScope::class)
                        ->whereNotNull('deleted_at')
                        ->where('deleted_at', '<=', $before)
                        ->chunkById(100, function ($rows) use (&$total): void {
                            foreach ($rows as $row) {
                                /** @var Model $row */
                                DB::transaction(fn () => $row->forceDelete());
                                $total++;
                            }
                        });
                }
            });
        });

        $this->info("Purged $total item(s).");

        return self::SUCCESS;
    }
}
