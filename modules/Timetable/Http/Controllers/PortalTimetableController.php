<?php

declare(strict_types=1);

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Students\Families;
use Modules\Students\Models\Student;
use Modules\Timetable\StudentWeek;

/** One student's week, for the portal: the student themself or their parents. */
final class PortalTimetableController extends Controller
{
    public function __construct(
        private readonly Families $families,
        private readonly StudentWeek $week,
        private readonly CurrentSchool $context,
    ) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        $this->families->mayView($this->currentUser($request), $student->id) || abort(404);

        return response()->json(['days' => $this->week->days(School::query()->findOrFail($this->context->idOrFail()), $student)]);
    }
}
