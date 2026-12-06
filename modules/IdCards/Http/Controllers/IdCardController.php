<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\IdCards\IdCards;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Enrollments;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * ID cards: the settings, who can get a card (a class's students, or the staff) and the PDF.
 * Staff cards need the right to see staff.
 */
final class IdCardController extends Controller
{
    public function __construct(
        private readonly IdCards $cards,
        private readonly SchoolSettings $settings,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function setup(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $sections = Section::query()->with('schoolClass')
            ->when(! $this->scope->seesAll($user), fn ($q) => $q->whereIn('id', $this->scope->sectionIds($user)))->get()
            ->filter(fn (Section $s): bool => $s->schoolClass !== null)
            ->sortBy(fn (Section $s): string => sprintf('%05d %s %s', $s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name));

        return response()->json([
            'settings' => $this->current(),
            'default_valid_until' => AcademicYear::query()->where('is_current', true)->first()?->ends_on->toDateString(),
            'sections' => $sections->map(fn (Section $s): array => ['id' => $s->ulid, 'label' => Enrollments::sectionLabel($s)])->values()->all(),
            'staff' => $this->staffAllowed($user),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'template' => ['sometimes', Rule::in(IdCards::TEMPLATES)],
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'back_text' => ['sometimes', 'nullable', 'string', 'max:200'],
            'contact' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $values = [];

        foreach ($data as $key => $value) {
            $values["idcards.$key"] = is_string($value) && in_array($key, ['back_text', 'contact'], true) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        $this->settings->update($values);

        return response()->json($this->current());
    }

    public function students(Request $request): JsonResponse
    {
        $section = $this->section($request, $this->currentUser($request));

        return response()->json(['data' => $this->cards->studentsOf($section)->map(fn (Student $s): array => [
            'id' => $s->ulid, 'name' => $s->fullName(), 'number' => $s->student_no, 'photo' => $s->photo_file_id !== null,
        ])->values()->all()]);
    }

    public function staff(Request $request): JsonResponse
    {
        $this->staffAllowed($this->currentUser($request)) || abort(403);

        return response()->json(['data' => $this->staffList()->map(fn (StaffProfile $p): array => [
            'id' => $p->ulid, 'name' => (string) ($p->membership->user->name ?? ''), 'number' => $p->staff_no, 'job_title' => $p->job_title,
        ])->values()->all()]);
    }

    public function pdf(Request $request): Response
    {
        $user = $this->currentUser($request);
        $data = $request->validate([
            'section' => ['required_without:staff', 'nullable', 'string'],
            'staff' => ['sometimes', 'boolean'],
            'only' => ['nullable', 'string', 'max:6000'],
            'layout' => ['required', Rule::in(['card', 'A4', 'Letter'])],
        ]);
        $only = isset($data['only']) ? array_values(array_unique(array_filter(explode(',', (string) $data['only'])))) : null;
        $section = null;

        if ($request->boolean('staff')) {
            $this->staffAllowed($user) || abort(403);
            $holders = $this->staffList();
            $key = fn (StaffProfile $p): string => $p->ulid;
        } else {
            $section = $this->section($request, $user);
            $holders = $this->cards->studentsOf($section);
            $key = fn (Student $s): string => $s->ulid;
        }

        if ($only !== null) {
            $holders = $holders->filter(fn ($h): bool => in_array($key($h), $only, true))->values();

            if ($holders->count() !== count($only)) {
                throw ValidationException::withMessages(['only' => __('Some people are not in this list any more. Reload the page.')]);
            }
        }

        if ($holders->isEmpty() || $holders->count() > IdCards::MAX_AT_ONCE) {
            throw ValidationException::withMessages(['only' => __('Choose 1 to :max people.', ['max' => IdCards::MAX_AT_ONCE])]);
        }

        $school = School::query()->findOrFail($this->context->idOrFail());
        $name = Str::slug($section === null ? 'staff-id-cards' : 'id-cards-'.$section->label()) ?: 'id-cards';
        $layout = (string) $data['layout'];

        return response($this->cards->pdf($school, $holders, $layout === 'A4' || $layout === 'Letter' ? $layout : 'card', $section), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{template: string, valid_until: string|null, back_text: string|null, contact: string|null}
     */
    private function current(): array
    {
        $get = fn (string $key): ?string => is_string($v = $this->settings->get("idcards.$key")) ? $v : null;

        return ['template' => $get('template') ?? 'classic', 'valid_until' => $get('valid_until'), 'back_text' => $get('back_text'),
            'contact' => $get('contact')];
    }

    /** A section the person may see (others answer "not found"). */
    private function section(Request $request, User $user): Section
    {
        $ulid = (string) $request->validate(['section' => ['required', 'string']])['section'];
        $section = Section::query()->with('schoolClass')->where('ulid', $ulid)->first() ?? abort(404);
        $this->scope->seesAll($user) || in_array($section->id, $this->scope->sectionIds($user), true) || abort(404);

        return $section;
    }

    private function staffAllowed(User $user): bool
    {
        return class_exists(StaffProfile::class) && $this->access->can($user, 'staff.view');
    }

    /**
     * Staff still working here, by name.
     *
     * @return Collection<int, StaffProfile>
     */
    private function staffList(): Collection
    {
        return StaffProfile::query()->with('membership.user')->whereNull('ended_on')
            ->whereHas('membership', fn ($q) => $q->where('status', Membership::STATUS_ACTIVE))->get()
            ->sortBy(fn (StaffProfile $p): string => mb_strtolower((string) ($p->membership->user->name ?? '')))->values();
    }
}
