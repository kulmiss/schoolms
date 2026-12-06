<?php

declare(strict_types=1);

namespace Modules\Staff\Http\Controllers;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Staff\Models\StaffBankDetail;
use Modules\Staff\Models\StaffDocument;
use Modules\Staff\Models\StaffProfile;
use Modules\Staff\StaffProfiles;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Staff records (D65): work details, personal details, qualifications, bank details
 * (encrypted, owner + accountant) and documents (contracts, certificates, ...).
 */
final class StaffController extends Controller
{
    private const PAGE = 50;

    public function __construct(
        private readonly StaffProfiles $profiles,
        private readonly Access $access,
        private readonly PrivateFiles $files,
        private readonly ActivityLog $activity,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $search = trim((string) ($data['search'] ?? ''));
        $like = addcslashes($search, '%_\\').'%';

        $page = Membership::query()
            ->with(['user', 'roleAssignments.role'])
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereHas('roleAssignments.role', fn ($r) => $r->whereIn('key', DefaultRoles::STAFF)->orWhereNull('key'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->orWhereIn('id', StaffProfile::query()->select('membership_id')
                    ->where('staff_no', 'like', $like)->orWhere('job_title', 'like', $like)->orWhere('department', 'like', $like))))
            ->orderBy('id')
            ->paginate(self::PAGE);

        // Members who got a staff role before this module existed get their record now.
        return response()->json([
            'data' => $page->getCollection()->map(function (Membership $m): array {
                $profile = $this->profiles->ensure($m);

                return [
                    'id' => $m->ulid,
                    'name' => $m->user?->name,
                    'staff_no' => $profile->staff_no,
                    'job_title' => $profile->job_title,
                    'department' => $profile->department,
                    'roles' => $this->roleNames($m),
                ];
            })->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Membership $membership): JsonResponse
    {
        return response()->json($this->present($this->profileOf($membership), $this->currentUser($request)));
    }

    public function update(Request $request, Membership $membership): JsonResponse
    {
        $user = $this->currentUser($request);
        $profile = $this->profileOf($membership);

        if ($this->field($user, 'staff.personal') !== FieldAccess::Edit && $request->hasAny(StaffProfile::PERSONAL_FIELDS)) {
            abort(403, __('You may not change these details.'));
        }

        $data = $request->validate([
            'job_title' => ['nullable', 'string', 'max:80'],
            'department' => ['nullable', 'string', 'max:80'],
            'employment_type' => ['nullable', Rule::in(StaffProfile::EMPLOYMENT_TYPES)],
            'started_on' => ['nullable', 'date_format:Y-m-d'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:started_on'],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'national_id' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_name' => ['nullable', 'string', 'max:120'],
            'emergency_phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
            'emergency_relation' => ['nullable', 'string', 'max:40'],
            'qualifications' => ['sometimes', 'array', 'max:20'],
            'qualifications.*.title' => ['required', 'string', 'max:120'],
            'qualifications.*.institution' => ['nullable', 'string', 'max:120'],
            'qualifications.*.year' => ['nullable', 'integer', 'min:1950', 'max:'.((int) date('Y') + 1)],
        ]);

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' ? null : $value;
            }
        }

        if (isset($data['qualifications'])) {
            $data['qualifications'] = array_values(array_map(static fn (array $q): array => [
                'title' => trim((string) $q['title']),
                'institution' => isset($q['institution']) && trim((string) $q['institution']) !== '' ? trim((string) $q['institution']) : null,
                'year' => isset($q['year']) ? (int) $q['year'] : null,
            ], $data['qualifications']));
        }

        $profile->update($data);

        return response()->json($this->present($profile->refresh(), $user));
    }

    public function updateBank(Request $request, Membership $membership): JsonResponse
    {
        $user = $this->currentUser($request);
        $profile = $this->profileOf($membership);

        if ($this->field($user, 'staff.bank') !== FieldAccess::Edit) {
            abort(403, __('You may not change these details.'));
        }

        $data = $request->validate([
            'bank_name' => ['nullable', 'string', 'max:120'],
            'branch_name' => ['nullable', 'string', 'max:120'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'mobile_money' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
        ]);

        DB::transaction(function () use ($profile, $data): void {
            $bank = StaffBankDetail::query()->firstOrNew(['staff_profile_id' => $profile->id]);
            $changed = [];

            foreach (StaffBankDetail::FIELDS as $key) {
                $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
                $value = $value === '' ? null : $value;

                if ($bank->getAttribute($key) !== $value) {
                    $changed[$key] = ['masked' => true];
                }

                $bank->setAttribute($key, $value);
            }

            $bank->save();

            if ($changed !== []) {
                // Only WHICH details changed: never the numbers themselves.
                $this->activity->record('staff.bank_changed', ['type' => 'staff', 'id' => $profile->ulid, 'label' => $profile->activityLabel()], $changed);
            }
        });

        return response()->json($this->present($profile->refresh(), $user));
    }

    public function storeDocument(Request $request, Membership $membership): JsonResponse
    {
        $user = $this->currentUser($request);
        $profile = $this->profileOf($membership);
        $this->mustEdit($user, 'staff.documents');

        $data = $request->validate([
            'file' => ['required', 'file'],
            'type' => ['required', Rule::in(StaffDocument::TYPES)],
            'title' => ['required', 'string', 'max:120'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
        $upload = $request->file('file');
        $upload instanceof UploadedFile || abort(422);

        $stored = $this->files->storeDocument($upload, 'staff.documents', $user);

        try {
            $document = StaffDocument::query()->create([
                'staff_profile_id' => $profile->id,
                'stored_file_id' => $stored->id,
                'type' => $data['type'],
                'title' => trim((string) $data['title']),
                'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
            ]);
        } catch (Throwable $e) {
            DB::transaction(fn () => $this->files->delete($stored));

            throw $e;
        }

        return response()->json($this->presentDocument($document->load('file')), 201);
    }

    public function download(Request $request, StaffDocument $document): StreamedResponse
    {
        if (! $this->field($this->currentUser($request), 'staff.documents')->canView()) {
            abort(403, __('You may not open staff documents.'));
        }

        return $this->files->download($document->file ?? abort(404), $document->title);
    }

    public function destroyDocument(Request $request, StaffDocument $document): JsonResponse
    {
        $this->mustEdit($this->currentUser($request), 'staff.documents');
        $document->delete();

        return response()->json(['ok' => true]);
    }

    /** The staff record of an active staff member; anybody else is "not found". */
    private function profileOf(Membership $membership): StaffProfile
    {
        if (! $this->profiles->isStaff($membership)) {
            abort(404);
        }

        return $this->profiles->ensure($membership);
    }

    private function field(User $user, string $field): FieldAccess
    {
        return $this->access->field($user, $field);
    }

    private function mustEdit(User $user, string $field): void
    {
        if ($this->field($user, $field) !== FieldAccess::Edit) {
            abort(403, __('You may not change these details.'));
        }
    }

    /**
     * @return list<string>
     */
    private function roleNames(Membership $membership): array
    {
        $names = [];

        foreach ($membership->roleAssignments as $assignment) {
            if ($assignment->role !== null) {
                $names[] = $assignment->role->is_system ? (string) __($assignment->role->name) : $assignment->role->name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StaffProfile $profile, User $user): array
    {
        $membership = $profile->membership()->with(['user', 'roleAssignments.role'])->firstOrFail();
        $personal = $this->field($user, 'staff.personal');
        $bank = $this->field($user, 'staff.bank');
        $documents = $this->field($user, 'staff.documents');
        $manages = $this->access->can($user, 'staff.manage');
        $contact = $this->field($user, 'member.contact')->canView();

        return [
            'id' => $membership->ulid,
            'name' => $membership->user?->name,
            'email' => $contact ? $membership->user?->email : null,
            'phone' => $contact ? $membership->user?->phone : null,
            'roles' => $this->roleNames($membership),
            'staff_no' => $profile->staff_no,
            'job_title' => $profile->job_title,
            'department' => $profile->department,
            'employment_type' => $profile->employment_type,
            'started_on' => $profile->started_on?->toDateString(),
            'ended_on' => $profile->ended_on?->toDateString(),
            'gender' => $profile->gender,
            'qualifications' => $profile->qualifications ?? [],
            'personal' => $personal->canView() ? [
                'date_of_birth' => $profile->date_of_birth?->toDateString(),
                'national_id' => $profile->national_id,
                'address' => $profile->address,
                'emergency_name' => $profile->emergency_name,
                'emergency_phone' => $profile->emergency_phone,
                'emergency_relation' => $profile->emergency_relation,
            ] : null,
            'bank' => $bank->canView() ? array_combine(StaffBankDetail::FIELDS, array_map(
                fn (string $k): ?string => $profile->bank?->getAttribute($k), StaffBankDetail::FIELDS)) : null,
            'documents' => $documents->canView()
                ? $profile->documents()->with('file')->get()->map(fn (StaffDocument $d): array => $this->presentDocument($d))->values()->all()
                : null,
            'can' => [
                'manage' => $manages,
                'edit_personal' => $manages && $personal === FieldAccess::Edit,
                // Bank details are kept by the accountant, who does not manage staff records otherwise.
                'edit_bank' => $bank === FieldAccess::Edit,
                'edit_documents' => $manages && $documents === FieldAccess::Edit,
                'manage_teaching' => $this->access->can($user, 'academic.manage'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDocument(StaffDocument $document): array
    {
        return [
            'id' => $document->ulid,
            'type' => $document->type,
            'title' => $document->title,
            'starts_on' => $document->starts_on?->toDateString(),
            'ends_on' => $document->ends_on?->toDateString(),
            'mime' => $document->file?->mime,
            'size' => $document->file?->size,
            'added_at' => $document->created_at?->toIso8601String(),
        ];
    }
}
