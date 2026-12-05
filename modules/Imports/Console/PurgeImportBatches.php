<?php

declare(strict_types=1);

namespace Modules\Imports\Console;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Modules\Imports\Models\ImportBatch;

/** Uploaded rows hold personal data: they never stay longer than one day. */
final class PurgeImportBatches extends Command
{
    protected $signature = 'imports:purge';

    protected $description = 'Delete import files that were not imported within a day';

    public function handle(CurrentSchool $context): int
    {
        $count = 0;

        School::query()->orderBy('id')->each(function (School $school) use ($context, &$count): void {
            $count += (int) $context->runAs($school, fn (): int => ImportBatch::query()
                ->where('created_at', '<', now()->subHours(ImportBatch::KEEP_HOURS))->get()->each->delete()->count());
        });

        $this->info("Deleted $count old import file(s).");

        return self::SUCCESS;
    }
}
