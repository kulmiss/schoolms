<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Activity\ChainVerifier;
use App\Models\School;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Checks every school's activity chain. A broken chain means someone changed or removed log rows.
 */
#[Signature('activity:verify {school? : Only this school (its code)}')]
#[Description('Check that no activity log row was changed or removed.')]
final class VerifyActivityLog extends Command
{
    public function handle(ChainVerifier $verifier): int
    {
        $code = $this->argument('school');
        $broken = 0;

        School::query()
            ->withTrashed()
            ->when(is_string($code), fn ($q) => $q->where('code', $code))
            ->orderBy('id')
            ->each(function (School $school) use ($verifier, &$broken): void {
                $result = $verifier->verify($school);

                if ($result->ok()) {
                    $this->line("{$school->code}: OK ({$result->checked} rows)");

                    return;
                }

                $broken++;
                $this->error("{$school->code}: BROKEN at row {$result->brokenAt} ({$result->problem})");
                Log::critical('Activity log chain is broken.', ['school_id' => $school->id] + $result->toArray());
            });

        return $broken === 0 ? self::SUCCESS : self::FAILURE;
    }
}
