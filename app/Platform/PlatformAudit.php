<?php

declare(strict_types=1);

namespace App\Platform;

use App\Activity\ActivityChain;
use App\Activity\ChainCheck;
use App\Models\PlatformAuditEntry;
use App\Models\School;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The private platform log: every action of platform staff. Only the platform owner reads it.
 */
final class PlatformAudit
{
    private const CHUNK = 500;

    /**
     * @param  array{type: string, id: string|null, label: string|null}|null  $subject
     * @param  array<string, mixed>  $changes
     */
    public function record(string $action, ?School $school = null, ?array $subject = null, array $changes = []): PlatformAuditEntry
    {
        $request = request();
        $id = Auth::id();

        return DB::transaction(fn (): PlatformAuditEntry => PlatformAuditEntry::query()->create([
            'actor_user_id' => $id === null ? null : (int) $id,
            'target_school_id' => $school?->id,
            'action' => $action,
            'subject_type' => $subject['type'] ?? null,
            'subject_id' => $subject['id'] ?? null,
            'subject_label' => isset($subject['label']) ? mb_substr($subject['label'], 0, 255) : null,
            'changes' => $changes,
            'ip' => $request->route() !== null ? $request->ip() : null,
        ]));
    }

    /**
     * Re-computes the whole chain. Same checks as the school log.
     */
    public function verify(): ChainCheck
    {
        $expectedSeq = 1;
        $prev = ActivityChain::GENESIS;
        $checked = 0;
        $lastSeq = 0;

        do {
            $rows = PlatformAuditEntry::query()->where('seq', '>', $lastSeq)->orderBy('seq')->limit(self::CHUNK)->get();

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

        $head = DB::table('chain_heads')->where('name', PlatformAuditEntry::CHAIN)->first(['seq', 'hash']);
        $headSeq = $head === null ? 0 : (int) $head->seq;
        $headHash = $head === null ? ActivityChain::GENESIS : ($head->hash ?? ActivityChain::GENESIS);

        if ($headSeq !== $lastSeq || ! hash_equals($headHash, $prev)) {
            return new ChainCheck($checked, $lastSeq + 1, 'head');
        }

        return new ChainCheck($checked);
    }
}
