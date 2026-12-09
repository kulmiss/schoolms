<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Auth\LoginIdentifier;
use App\Auth\UsernameSuggester;
use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccountController extends Controller
{
    public function loginHistory(Request $request): JsonResponse
    {
        $events = LoginEvent::query()
            ->where('user_id', $this->currentUser($request)->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (LoginEvent $e): array => [
                'method' => $e->method,
                'result' => $e->result,
                'ip_address' => $e->ip_address,
                'user_agent' => $e->user_agent,
                'at' => $e->created_at->toIso8601String(),
            ]);

        return response()->json(['data' => $events]);
    }

    /**
     * Is this username free? If not, suggest free ones (D2).
     */
    public function checkUsername(Request $request, UsernameSuggester $suggester, CurrentSchool $context): JsonResponse
    {
        $request->validate(['username' => ['required', 'string', 'max:64']]);
        $username = LoginIdentifier::normalizeUsername($request->string('username')->toString());

        if (! LoginIdentifier::isValidUsername($username)) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'suggestions' => $suggester->suggest($username, $context->get()?->code),
            ]);
        }

        $available = $suggester->isAvailable($username);

        return response()->json([
            'valid' => true,
            'available' => $available,
            'suggestions' => $available ? [] : $suggester->suggest($username, $context->get()?->code),
        ]);
    }
}
