<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\PlatformRole;
use Illuminate\Http\Request;

abstract class PlatformController extends Controller
{
    protected function role(Request $request): PlatformRole
    {
        $user = $this->currentUser($request);

        return PlatformRole::tryFrom((string) $user->platform_role) ?? abort(404);
    }

    protected function staff(Request $request): User
    {
        return $this->currentUser($request);
    }
}
