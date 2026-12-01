<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\PlatformAuditEntry;
use App\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The private platform log. Platform owner only.
 */
final class AuditController extends PlatformController
{
    private const PAGE = 50;

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['before' => ['nullable', 'integer', 'min:1']]);

        $rows = PlatformAuditEntry::query()
            ->with(['actor:id,name', 'targetSchool:id,name'])
            ->when(isset($data['before']), fn ($q) => $q->where('seq', '<', (int) $data['before']))
            ->orderByDesc('seq')
            ->limit(self::PAGE + 1)
            ->get();

        $hasMore = $rows->count() > self::PAGE;
        $page = $rows->take(self::PAGE);

        return response()->json([
            'data' => $page->map(fn (PlatformAuditEntry $e): array => [
                'id' => $e->seq,
                'at' => $e->created_at->toIso8601ZuluString(),
                'actor' => $e->actor === null ? null : ['name' => $e->actor->name],
                'school' => $e->targetSchool?->name,
                'action' => $e->action,
                'subject' => $e->subject_type === null ? null : ['type' => $e->subject_type, 'id' => $e->subject_id, 'label' => $e->subject_label],
                'changes' => $e->changes,
                'ip' => $e->ip,
            ])->values(),
            'next_before' => $hasMore ? $page->last()?->seq : null,
        ]);
    }

    public function verify(PlatformAudit $audit): JsonResponse
    {
        return response()->json($audit->verify()->toArray());
    }
}
