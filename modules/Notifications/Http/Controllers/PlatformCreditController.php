<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Notifications\Credits;
use Modules\Notifications\Models\MessageCredit;

/** Super Admin: a school's SMS/WhatsApp credits (D119). Added by hand for now; online payment in Phase 8. */
final class PlatformCreditController extends Controller
{
    public function __construct(
        private readonly Credits $credits,
        private readonly PlatformAudit $audit,
    ) {}

    public function show(School $school): JsonResponse
    {
        return response()->json([
            'balance' => $this->credits->balance($school->id),
            'lines' => MessageCredit::query()->withoutGlobalScopes()->where('school_id', $school->id)->orderByDesc('id')->limit(50)->get()
                ->map(fn (MessageCredit $c): array => ['kind' => $c->kind, 'change' => $c->change, 'note' => $c->note,
                    'at' => $c->created_at?->toIso8601String()])->values()->all(),
        ]);
    }

    public function add(Request $request, School $school): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'], 'note' => ['required', 'string', 'max:255']]);

        try {
            $this->credits->add($school, (int) $data['amount'], trim((string) $data['note']), $this->currentUser($request)->id);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        $this->audit->record('school.credits_added', $school, null, ['amount' => ['new' => (int) $data['amount']], 'note' => ['new' => $data['note']]]);

        return $this->show($school);
    }
}
