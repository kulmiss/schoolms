<?php

declare(strict_types=1);

namespace Modules\Notices\Http\Controllers;

use App\Access\DefaultRoles;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Notices\Models\NoticeGroup;
use Modules\Notices\Models\NoticeGroupMember;
use Modules\Students\Models\Student;

/** Named lists of students and staff for notices (D127). The office (notices.send_all) keeps them. */
final class GroupController extends Controller
{
    public function __construct(private readonly CurrentSchool $context) {}

    public function index(): JsonResponse
    {
        $groups = NoticeGroup::query()->withCount([
            'members as students' => fn ($q) => $q->whereNotNull('student_id'),
            'members as staff' => fn ($q) => $q->whereNotNull('membership_id'),
        ])->orderBy('name')->get();

        return response()->json(['data' => $groups->map(fn (NoticeGroup $g): array => ['id' => $g->ulid, 'name' => $g->name,
            'students' => (int) $g->getAttribute('students'), 'staff' => (int) $g->getAttribute('staff')])->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $name = $this->name($request);
        $group = NoticeGroup::query()->create(['name' => $name]);

        return response()->json(['id' => $group->ulid, 'name' => $group->name, 'students' => 0, 'staff' => 0], 201);
    }

    public function update(Request $request, NoticeGroup $group): JsonResponse
    {
        $group->update(['name' => $this->name($request, $group)]);

        return response()->json(['id' => $group->ulid, 'name' => $group->name]);
    }

    public function destroy(NoticeGroup $group): JsonResponse
    {
        // Sent notices keep the group's name (saved with the notice).
        $group->delete();

        return response()->json(['ok' => true]);
    }

    public function show(NoticeGroup $group): JsonResponse
    {
        $members = NoticeGroupMember::query()->where('notice_group_id', $group->id)->get();
        $students = Student::query()->whereIn('id', $members->pluck('student_id')->filter())->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'ulid', 'first_name', 'last_name', 'student_no']);
        $staff = Membership::query()->with('user:id,name')->whereIn('id', $members->pluck('membership_id')->filter())->get();

        return response()->json([
            'id' => $group->ulid, 'name' => $group->name,
            'students' => $students->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => trim($s->first_name.' '.$s->last_name),
                'number' => $s->student_no])->values()->all(),
            'staff' => $staff->map(fn (Membership $m): array => ['id' => $m->ulid, 'name' => (string) ($m->user->name ?? '')])
                ->sortBy('name')->values()->all(),
        ]);
    }

    /** Students and staff whose name matches, to add to a group. */
    public function people(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $data['q'])).'%';
        $students = Student::query()->where('status', 'active')
            ->where(fn ($q) => $q->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('student_no', 'like', $term))
            ->orderBy('last_name')->orderBy('first_name')->limit(20)->get(['id', 'ulid', 'first_name', 'last_name', 'student_no']);
        $staff = Membership::query()->with('user:id,name')->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', MembershipRole::query()->whereIn('role_id', $this->staffRoles())->select('membership_id'))
            ->whereHas('user', fn ($q) => $q->where('name', 'like', $term))->limit(20)->get();

        return response()->json([
            'students' => $students->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => trim($s->first_name.' '.$s->last_name),
                'number' => $s->student_no])->values()->all(),
            'staff' => $staff->map(fn (Membership $m): array => ['id' => $m->ulid, 'name' => (string) ($m->user->name ?? '')])->sortBy('name')->values()->all(),
        ]);
    }

    /** Replaces the group's members with these students and staff. */
    public function members(Request $request, NoticeGroup $group): JsonResponse
    {
        $data = $request->validate([
            'students' => ['present', 'array', 'max:5000'], 'students.*' => ['string', 'max:30'],
            'staff' => ['present', 'array', 'max:1000'], 'staff.*' => ['string', 'max:30'],
        ]);
        $students = Student::query()->whereIn('ulid', (array) $data['students'])->pluck('id');
        $staff = Membership::query()->whereIn('ulid', (array) $data['staff'])
            ->whereIn('id', MembershipRole::query()->whereIn('role_id', $this->staffRoles())->select('membership_id'))->pluck('id');

        if ($students->count() !== count(array_unique((array) $data['students'])) || $staff->count() !== count(array_unique((array) $data['staff']))) {
            return response()->json(['message' => __('Some of these people are not in this school (or not staff).'),
                'errors' => ['members' => [__('Some of these people are not in this school (or not staff).')]]], 422);
        }

        DB::transaction(function () use ($group, $students, $staff): void {
            NoticeGroupMember::query()->where('notice_group_id', $group->id)->delete();
            $rows = [
                ...$students->map(fn ($id): array => ['notice_group_id' => $group->id, 'student_id' => (int) $id, 'membership_id' => null])->all(),
                ...$staff->map(fn ($id): array => ['notice_group_id' => $group->id, 'student_id' => null, 'membership_id' => (int) $id])->all(),
            ];

            foreach ($rows as $row) {
                NoticeGroupMember::query()->create($row);
            }
        });

        return $this->show($group);
    }

    /** @return Builder<Role> roles that make someone staff (any but parent or student; custom roles count) */
    private function staffRoles(): Builder
    {
        return Role::query()->where(fn ($q) => $q->whereNull('key')->orWhereNotIn('key', [DefaultRoles::PARENT, DefaultRoles::STUDENT]))->select('id');
    }

    private function name(Request $request, ?NoticeGroup $group = null): string
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80',
            Rule::unique('notice_groups', 'name')->where('school_id', $this->context->idOrFail())->ignore($group?->id)]]);

        return trim((string) $data['name']);
    }
}
