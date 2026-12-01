<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Activity\ChainVerifier;
use App\Http\Controllers\Controller;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The school activity log: read-only list (newest first) and a chain check.
 */
final class ActivityController extends Controller
{
    private const PAGE = 50;

    public function __construct(
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
            'before' => ['nullable', 'integer', 'min:1'],
        ]);

        $showIp = $this->access->isOwner($this->currentUser($request));

        $rows = ActivityEntry::query()
            ->with('actor:id,name,platform_role')
            ->when(isset($data['type']), fn ($q) => $q->where('subject_type', $data['type']))
            ->when(isset($data['before']), fn ($q) => $q->where('seq', '<', (int) $data['before']))
            ->orderByDesc('seq')
            ->limit(self::PAGE + 1)
            ->get();

        $hasMore = $rows->count() > self::PAGE;
        $page = $rows->take(self::PAGE);

        // SchoolMS staff who are not members of this school show as "SchoolMS team", not by name.
        $staffIds = $page->filter(fn (ActivityEntry $e): bool => $e->actor?->platform_role !== null)->pluck('actor_user_id')->unique()->all();
        $memberIds = $staffIds === [] ? [] : Membership::query()->whereIn('user_id', $staffIds)->pluck('user_id')->all();

        return response()->json([
            'data' => $page->map(fn (ActivityEntry $e): array => [
                'id' => $e->seq,
                'at' => $e->created_at->toIso8601ZuluString(),
                'actor' => $e->actor === null ? null : [
                    'name' => $e->actor->platform_role !== null && ! in_array($e->actor_user_id, $memberIds, true)
                        ? __('SchoolMS team')
                        : $e->actor->name,
                ],
                'action' => $e->action,
                'subject' => $e->subject_type === null ? null : [
                    'type' => $e->subject_type,
                    'id' => $e->subject_id,
                    'label' => $this->translateLabel($e->subject_label),
                ],
                'changes' => $this->translateChanges($e->changes),
                'ip' => $showIp ? $e->ip : null,
            ])->values(),
            'next_before' => $hasMore ? $page->last()?->seq : null,
        ]);
    }

    public function verify(ChainVerifier $verifier): JsonResponse
    {
        $school = $this->context->get() ?? abort(403);

        return response()->json($verifier->verify($school)->toArray());
    }

    /** Prebuilt role names are stored as translation keys (roles.teacher). */
    private function translateLabel(?string $label): ?string
    {
        if ($label === null) {
            return null;
        }

        return (string) preg_replace_callback('/\broles\.[a-z_]+\b/', fn (array $m): string => __($m[0]), $label);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function translateChanges(array $changes): array
    {
        foreach ($changes as $field => $change) {
            if (! is_array($change)) {
                continue;
            }

            foreach (['old', 'new'] as $side) {
                if (isset($change[$side]) && is_string($change[$side])) {
                    $changes[$field][$side] = $this->translateLabel($change[$side]);
                } elseif (isset($change[$side]) && is_array($change[$side]) && array_is_list($change[$side])) {
                    $changes[$field][$side] = array_map(
                        fn (mixed $v): mixed => is_string($v) ? $this->translateLabel($v) : $v,
                        $change[$side],
                    );
                }
            }
        }

        return $changes;
    }
}
