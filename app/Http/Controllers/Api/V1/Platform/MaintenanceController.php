<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\School;
use App\Platform\Maintenance;
use App\Platform\PlatformAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Maintenance mode (D171): for all schools, or one school. Owner only.
 */
final class MaintenanceController extends PlatformController
{
    public function __construct(
        private readonly Maintenance $maintenance,
        private readonly PlatformAudit $audit,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['all' => $this->maintenance->forAll()]);
    }

    public function updateAll(Request $request): JsonResponse
    {
        [$message, $until] = $this->choice($request);

        DB::transaction(function () use ($message, $until): void {
            $this->maintenance->setAll($message, $until);
            $this->audit->record($message === null ? 'maintenance.off' : 'maintenance.on', null, ['type' => 'maintenance', 'id' => 'all', 'label' => 'All schools'], [
                'message' => ['new' => $message],
                'until' => ['new' => $until?->toIso8601ZuluString()],
            ]);
        });

        return response()->json(['all' => $this->maintenance->forAll()]);
    }

    public function updateSchool(Request $request, School $school): JsonResponse
    {
        [$message, $until] = $this->choice($request);

        DB::transaction(function () use ($school, $message, $until): void {
            $this->maintenance->setSchool($school, $message, $until);
            $this->audit->record($message === null ? 'maintenance.off' : 'maintenance.on', $school, ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name], [
                'message' => ['new' => $message],
                'until' => ['new' => $until?->toIso8601ZuluString()],
            ]);
        });

        return response()->json(['maintenance' => $this->maintenance->forSchool($school->refresh())]);
    }

    /**
     * @return array{0: string|null, 1: CarbonImmutable|null} message null = off
     */
    private function choice(Request $request): array
    {
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'message' => ['required_if:on,true', 'nullable', 'string', 'min:5', 'max:300'],
            // Always an end time, at most 7 days away: maintenance is never left on by mistake.
            'until' => ['required_if:on,true', 'nullable', 'date', 'after:now', 'before_or_equal:'.now()->addDays(7)->toIso8601String()],
        ]);

        if (! $data['on']) {
            return [null, null];
        }

        return [trim((string) $data['message']), CarbonImmutable::parse((string) $data['until'])->utc()];
    }
}
