<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Http\Controllers\Controller;
use App\Search\SearchRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchController extends Controller
{
    public function __invoke(Request $request, SearchRegistry $registry): JsonResponse
    {
        $query = trim($request->string('q')->toString());

        if (mb_strlen($query) < 2 || mb_strlen($query) > 80) {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => $registry->search($this->currentUser($request), $query)]);
    }
}
