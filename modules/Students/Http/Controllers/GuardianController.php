<?php

declare(strict_types=1);

namespace Modules\Students\Http\Controllers;

use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\StudentScope;

/**
 * Guardians (parents and others) and their links to students.
 * One guardian can be linked to several students (brothers and sisters).
 */
final class GuardianController extends Controller
{
    public function __construct(
        private readonly FieldGuard $fields,
        private readonly ActivityLog $activity,
        private readonly StudentScope $scope,
    ) {}

    /** Find an existing guardian to link (by name, or by phone for people who may see phones). */
    public function search(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $q = trim((string) $request->validate(['search' => ['required', 'string', 'min:2', 'max:60']])['search']);
        $like = addcslashes($q, '%_\\').'%';
        $contact = $this->fields->level($user, 'students.contact');

        $found = Guardian::query()
            ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->when($contact->canView(), fn ($p) => $p->orWhere('phone', 'like', $like)))
            // Teachers find only guardians of students they may see.
            ->when(! $this->scope->seesAll($user), fn ($g) => $g->whereIn('id', StudentGuardian::query()->select('guardian_id')
                ->whereIn('student_id', $this->scope->apply(Student::query(), $user)->select('id'))))
            ->withCount('studentLinks')
            ->orderBy('last_name')->limit(10)->get();

        return response()->json(['data' => $found->map(fn (Guardian $g): array => [
            'id' => $g->ulid,
            'name' => $g->fullName(),
            'phone' => $contact->canView() ? $g->phone : null,
            'students' => (int) $g->getAttribute('student_links_count'),
        ])->values()]);
    }

    public function store(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $link = $this->validatedLink($request);
        $existing = $request->validate(['guardian' => ['nullable', 'string'], 'allow_duplicate' => ['nullable', 'boolean']]);

        if (isset($existing['guardian'])) {
            $guardian = Guardian::query()->where('ulid', $existing['guardian'])->first()
                ?? throw ValidationException::withMessages(['guardian' => __('Unknown guardian.')]);
        } else {
            $details = $this->validatedDetails($request, $user);

            if (! $request->boolean('allow_duplicate') && isset($details['phone'])) {
                $same = Guardian::query()->where('phone', $details['phone'])->first();

                if ($same !== null) {
                    return response()->json([
                        'message' => __('A guardian with this phone number already exists. Link them instead?'),
                        'code' => 'possible_duplicate',
                        'matches' => [['id' => $same->ulid, 'name' => $same->fullName()]],
                    ], 409);
                }
            }

            $guardian = null;
        }

        $row = DB::transaction(function () use ($student, $guardian, $link, $request, $user): StudentGuardian {
            $guardian ??= Guardian::query()->create($this->validatedDetails($request, $user));

            if (StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists()) {
                throw ValidationException::withMessages(['guardian' => __('This guardian is already linked to the student.')]);
            }

            if ($link['is_primary']) {
                StudentGuardian::query()->where('student_id', $student->id)->update(['is_primary' => false]);
            }

            $row = StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id] + $link);
            $this->log('student.guardian_linked', $student, $guardian, $link);

            return $row;
        });

        return response()->json($this->present($row, $user), 201);
    }

    public function updateLink(Request $request, StudentGuardian $link): JsonResponse
    {
        $data = $this->validatedLink($request);
        $student = $link->student ?? abort(404);

        DB::transaction(function () use ($link, $data, $student): void {
            if ($data['is_primary']) {
                StudentGuardian::query()->where('student_id', $student->id)->whereKeyNot($link->id)->update(['is_primary' => false]);
            }

            $link->update($data);

            if ($link->guardian !== null) {
                $this->log('student.guardian_changed', $student, $link->guardian, $data);
            }
        });

        return response()->json($this->present($link->refresh(), $this->currentUser($request)));
    }

    public function destroyLink(StudentGuardian $link): JsonResponse
    {
        $student = $link->student ?? abort(404);
        $guardian = $link->guardian;

        DB::transaction(function () use ($link, $student, $guardian): void {
            $link->delete();

            if ($guardian !== null) {
                $this->log('student.guardian_unlinked', $student, $guardian, []);

                // A guardian linked to no student and with no sign-in is not kept (less personal data).
                if ($guardian->user_id === null && ! StudentGuardian::query()->where('guardian_id', $guardian->id)->exists()) {
                    $guardian->delete();
                }
            }
        });

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, Guardian $guardian): JsonResponse
    {
        $user = $this->currentUser($request);
        $guardian->update($this->validatedDetails($request, $user));
        $contact = $this->fields->level($user, 'students.contact');
        $identity = $this->fields->level($user, 'students.identity');

        return response()->json(self::presentGuardian($guardian->refresh(), $contact, $identity));
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentLink(StudentGuardian $link, FieldAccess $contact, FieldAccess $identity): array
    {
        return [
            'link' => $link->ulid,
            'relation' => $link->relation,
            'is_primary' => $link->is_primary,
            'is_emergency' => $link->is_emergency,
            'can_pick_up' => $link->can_pick_up,
        ] + ($link->guardian === null ? [] : self::presentGuardian($link->guardian, $contact, $identity));
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentGuardian(Guardian $g, FieldAccess $contact, FieldAccess $identity): array
    {
        return [
            'id' => $g->ulid,
            'first_name' => $g->first_name,
            'last_name' => $g->last_name,
            'name' => $g->fullName(),
            'occupation' => $g->occupation,
            'contact' => $contact->canView() ? ['phone' => $g->phone, 'email' => $g->email, 'address' => $g->address] : null,
            'national_id' => $identity->canView() ? $g->national_id : null,
            'has_login' => $g->user_id !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StudentGuardian $link, User $user): array
    {
        return self::presentLink($link->load('guardian'), $this->fields->level($user, 'students.contact'), $this->fields->level($user, 'students.identity'));
    }

    /**
     * @return array{relation: string, is_primary: bool, is_emergency: bool, can_pick_up: bool}
     */
    private function validatedLink(Request $request): array
    {
        $data = $request->validate([
            'relation' => ['required', Rule::in(StudentGuardian::RELATIONS)],
            'is_primary' => ['nullable', 'boolean'],
            'is_emergency' => ['nullable', 'boolean'],
            'can_pick_up' => ['nullable', 'boolean'],
        ]);

        return [
            'relation' => $data['relation'],
            'is_primary' => (bool) ($data['is_primary'] ?? false),
            'is_emergency' => (bool) ($data['is_emergency'] ?? false),
            'can_pick_up' => (bool) ($data['can_pick_up'] ?? true),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function validatedDetails(Request $request, User $user): array
    {
        $this->fields->assertCanWrite($user, $request->only([...Guardian::CONTACT_FIELDS, ...Guardian::IDENTITY_FIELDS]), [
            'students.contact' => Guardian::CONTACT_FIELDS,
            'students.identity' => Guardian::IDENTITY_FIELDS,
        ]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'occupation' => ['nullable', 'string', 'max:80'],
            'national_id' => ['nullable', 'string', 'max:60'],
        ]);

        $out = [];

        foreach ($data as $key => $value) {
            $value = is_string($value) ? trim($value) : null;
            $out[$key] = $value === '' ? null : $value;
        }

        // Phones are stored without spaces, so the same number is always found again.
        if (isset($out['phone'])) {
            $out['phone'] = (string) preg_replace('/[^0-9+]/', '', $out['phone']);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $link
     */
    private function log(string $action, Student $student, Guardian $guardian, array $link): void
    {
        $changes = ['guardian' => ['new' => $guardian->fullName()]];

        foreach ($link as $key => $value) {
            $changes[$key] = ['new' => $value];
        }

        $this->activity->record($action, ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], $changes);
    }
}
