<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Dashboard\DashboardWidgets;
use App\Http\Controllers\Controller;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The home dashboard: every box the person may see, from the modules that are on. */
final class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardWidgets $widgets, CurrentSchool $context): JsonResponse
    {
        $user = $this->currentUser($request);
        $school = $context->get() ?? abort(404);
        $shown = [];

        foreach ($widgets->for($school) as $key => $widget) {
            $data = $widget->widget($user);

            if ($data !== null) {
                $shown[] = ['key' => $key] + $data;
            }
        }

        return response()->json(['currency' => $school->currency, 'widgets' => $shown]);
    }
}
