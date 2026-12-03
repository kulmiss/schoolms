<?php

declare(strict_types=1);

namespace Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\User;
use App\Portal\PortalCards;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/** The parent portal: my children, and the cards modules give for each (D135). */
final class PortalController extends Controller
{
    public function __construct(
        private readonly Families $families,
        private readonly PortalCards $cards,
        private readonly CurrentSchool $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $ids = $this->families->childrenOf($user->id);
        $year = Enrollments::currentYear();
        $places = Enrollment::query()->where('academic_year_id', $year->id ?? 0)->whereIn('student_id', $ids)->whereNull('ends_on')
            ->pluck('section_id', 'student_id');
        $sections = Section::query()->with('schoolClass')->whereIn('id', $places->values())->get()->keyBy('id');
        $children = Student::query()->whereIn('id', $ids)->get()->keyBy('id');

        return response()->json([
            'children' => array_map(function (int $id) use ($children, $places, $sections): array {
                $student = $children->get($id) ?? throw new \LogicException('Child missing.');
                $section = $sections->get((int) ($places[$id] ?? 0));

                return ['id' => $student->ulid, 'name' => trim($student->first_name.' '.$student->last_name), 'number' => $student->student_no,
                    'place' => $section === null ? null : trim(($section->schoolClass->name ?? '').' '.$section->name)];
            }, $ids),
            'cards' => $this->render($user, null),
        ]);
    }

    /** The student's own page: their cards (no fees, brief). */
    public function me(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $id = $this->families->selfStudentId($user->id);
        $student = $id === null ? null : Student::query()->find($id);

        if ($student === null) {
            return response()->json(['student' => null, 'cards' => []]);
        }

        $year = Enrollments::currentYear();
        $sectionId = Enrollment::query()->where('academic_year_id', $year->id ?? 0)->where('student_id', $student->id)->whereNull('ends_on')->value('section_id');
        $section = $sectionId === null ? null : Section::query()->with('schoolClass')->whereKey((int) $sectionId)->first();

        return response()->json([
            'student' => ['id' => $student->ulid, 'name' => trim($student->first_name.' '.$student->last_name), 'number' => $student->student_no,
                'place' => $section === null ? null : trim(($section->schoolClass->name ?? '').' '.$section->name)],
            'cards' => [...$this->render($user, $student->id, 'student'), ...$this->render($user, null, 'student')],
        ]);
    }

    public function child(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->families->isParentOf($user->id, $student->id) || abort(404);

        return response()->json(['id' => $student->ulid, 'cards' => $this->render($user, $student->id)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function render(User $user, ?int $studentId, string $audience = 'parent'): array
    {
        $school = School::query()->findOrFail($this->context->idOrFail());
        $out = [];

        foreach ($this->cards->for($school, $audience) as $key => $card) {
            if ($card->perChild() !== ($studentId !== null)) {
                continue;
            }

            // A card that fails must not take the whole page down.
            $data = rescue(fn (): ?array => $card->card($user, $studentId, $audience), null);

            if ($data !== null) {
                $out[] = ['key' => $key] + $data;
            }
        }

        return $out;
    }
}
