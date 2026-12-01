<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class LoginRecorder
{
    public function record(Request $request, ?User $user, string $method, string $result): void
    {
        LoginEvent::query()->create([
            'user_id' => $user?->id,
            'method' => $method,
            'result' => $result,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
    }
}
