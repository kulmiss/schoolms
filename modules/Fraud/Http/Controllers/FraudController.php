<?php

declare(strict_types=1);

namespace Modules\Fraud\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Fraud\Models\FraudAlert;

/** The owner's fraud alerts (newest first) and the limits that raise them (D163). */
final class FraudController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly SchoolSettings $settings) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:10000']]);
        $page = FraudAlert::query()->orderByDesc('created_at')->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'unseen' => FraudAlert::query()->whereNull('seen_at')->count(),
            'data' => collect($page->items())->map(fn (FraudAlert $a): array => self::present($a))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function seen(FraudAlert $alert): JsonResponse
    {
        if ($alert->seen_at === null) {
            $alert->update(['seen_at' => now()]);
        }

        return response()->json(self::present($alert));
    }

    public function seenAll(): JsonResponse
    {
        return response()->json(['seen' => FraudAlert::query()->whereNull('seen_at')->update(['seen_at' => now()])]);
    }

    public function settings(): JsonResponse
    {
        return response()->json($this->current());
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mark_points' => ['required', 'integer', 'min:1', 'max:100'],
            'deletions_per_hour' => ['required', 'integer', 'min:2', 'max:500'],
            'voids_per_day' => ['required', 'integer', 'min:2', 'max:100'],
        ]);
        $this->settings->update(['fraud.mark_points' => (int) $data['mark_points'], 'fraud.deletions_per_hour' => (int) $data['deletions_per_hour'],
            'fraud.voids_per_day' => (int) $data['voids_per_day']]);

        return response()->json($this->current());
    }

    /**
     * @return array{mark_points: int, deletions_per_hour: int, voids_per_day: int}
     */
    private function current(): array
    {
        return ['mark_points' => $this->settings->int('fraud.mark_points'), 'deletions_per_hour' => $this->settings->int('fraud.deletions_per_hour'),
            'voids_per_day' => $this->settings->int('fraud.voids_per_day')];
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(FraudAlert $a): array
    {
        return ['id' => $a->ulid, 'kind' => $a->kind, 'who' => $a->user_name, 'label' => $a->label, 'details' => $a->details,
            'at' => $a->created_at->toIso8601String(), 'seen' => $a->seen_at !== null];
    }
}
