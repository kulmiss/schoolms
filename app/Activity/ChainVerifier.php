<?php

declare(strict_types=1);

namespace App\Activity;

use App\Models\ActivityEntry;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * Re-computes every hash of a school's activity chain, in order.
 *
 * Finds: a changed row (hash), a removed row in the middle (gap / link),
 * and removed newest rows (head: the school's stored head no longer matches).
 */
final class ChainVerifier
{
    private const CHUNK = 500;

    public function __construct(private readonly CurrentSchool $context) {}

    public function verify(School $school): ChainCheck
    {
        return $this->context->runAs($school, function () use ($school): ChainCheck {
            $expectedSeq = 1;
            $prev = ActivityChain::GENESIS;
            $checked = 0;
            $lastSeq = 0;

            do {
                $rows = ActivityEntry::query()->where('seq', '>', $lastSeq)->orderBy('seq')->limit(self::CHUNK)->get();

                foreach ($rows as $row) {
                    $fields = $row->hashFields();

                    if ($fields['seq'] !== $expectedSeq) {
                        return new ChainCheck($checked, $expectedSeq, 'gap');
                    }

                    if ($fields['prev_hash'] !== $prev) {
                        return new ChainCheck($checked, $fields['seq'], 'link');
                    }

                    $hash = ActivityChain::hash($fields);

                    if (! hash_equals($hash, (string) $row->getAttributes()['hash'])) {
                        return new ChainCheck($checked, $fields['seq'], 'hash');
                    }

                    $prev = $hash;
                    $lastSeq = $fields['seq'];
                    $expectedSeq++;
                    $checked++;
                }
            } while ($rows->count() === self::CHUNK);

            $head = DB::table('schools')->where('id', $school->id)->first(['activity_seq', 'activity_head']);
            $headHash = $head === null ? ActivityChain::GENESIS : ($head->activity_head ?? ActivityChain::GENESIS);

            if ($head === null || (int) $head->activity_seq !== $lastSeq || ! hash_equals($headHash, $prev)) {
                return new ChainCheck($checked, $lastSeq + 1, 'head');
            }

            return new ChainCheck($checked);
        });
    }
}
