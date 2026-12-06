<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Platform\Impersonation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The "End" button of the "Viewing as" banner (D162). The owner is the user here (ViewAs). */
final class ViewAsEndController extends Controller
{
    public function __invoke(Request $request, Impersonation $impersonation): JsonResponse
    {
        $data = Impersonation::current($request);

        if ($data === null) {
            return response()->json(['ok' => true, 'school' => null]);
        }

        $school = School::query()->find($data['school']);
        $impersonation->end($request, 'ended');

        return response()->json(['ok' => true, 'school' => $school?->ulid]);
    }
}
