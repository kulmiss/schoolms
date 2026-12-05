<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Billing\TellPlatform;
use App\Http\Controllers\Controller;
use App\Models\ClosureRequest;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The owner asks SchoolMS to close the school (brief); Super Admin decides. Owner only. */
final class ClosureController extends Controller
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $this->owner($request);
        $open = ClosureRequest::query()->where('status', ClosureRequest::OPEN)->latest('id')->first();

        return response()->json(['request' => $open === null ? null : [
            'id' => $open->ulid,
            'reason' => $open->reason,
            'created_at' => $open->created_at?->toIso8601ZuluString(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $school = $this->owner($request);
        $user = $this->currentUser($request);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            // The owner types the school code: closing is never one stray tap.
            'code' => ['required', 'string'],
        ]);

        if (mb_strtolower(trim($data['code'])) !== mb_strtolower($school->code)) {
            abort(422, __('Type the school code to confirm.'));
        }

        if ($school->is_demo) {
            abort(422, __('The demo school cannot be closed.'));
        }

        $row = DB::transaction(function () use ($school, $user, $data): ClosureRequest {
            School::query()->whereKey($school->id)->lockForUpdate()->first();

            if (ClosureRequest::query()->where('status', ClosureRequest::OPEN)->exists()) {
                abort(409, __('You already asked. We will answer soon.'));
            }

            return ClosureRequest::query()->create(['user_id' => $user->id, 'reason' => trim($data['reason']), 'status' => ClosureRequest::OPEN]);
        });

        TellPlatform::send(
            (string) __('Closure request: :school', ['school' => $school->name]),
            (string) __(":school (:code) asks to close.\nFrom: :name <:email>\n:reason", [
                'school' => $school->name, 'code' => $school->code, 'name' => $user->name, 'email' => (string) $user->email, 'reason' => $row->reason,
            ]),
        );

        return response()->json(['id' => $row->ulid], 201);
    }

    /** The owner changed their mind before Super Admin answered. */
    public function withdraw(Request $request): JsonResponse
    {
        $this->owner($request);
        $updated = ClosureRequest::query()->where('status', ClosureRequest::OPEN)->update(['status' => ClosureRequest::WITHDRAWN, 'updated_at' => now()]);

        return $updated === 0 ? abort(404) : response()->json(['ok' => true]);
    }

    private function owner(Request $request): School
    {
        if (! $this->access->isOwner($this->currentUser($request))) {
            abort(403);
        }

        return $this->context->get() ?? abort(403);
    }
}
