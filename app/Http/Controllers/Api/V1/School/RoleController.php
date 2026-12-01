<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Access\Catalog;
use App\Access\DefaultRoles;
use App\Access\FieldAccess;
use App\Http\Controllers\Controller;
use App\Models\MembershipRole;
use App\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RoleController extends Controller
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Access $access,
    ) {}

    public function catalog(): JsonResponse
    {
        return response()->json([
            'permissions' => $this->catalog->permissions(),
            'fields' => $this->catalog->fields(),
        ]);
    }

    public function index(): JsonResponse
    {
        $counts = MembershipRole::query()->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id');

        $roles = Role::query()->orderByDesc('is_system')->orderBy('id')->get()->map(fn (Role $role): array => $this->present($role) + [
            'members' => (int) ($counts[$role->id] ?? 0),
        ]);

        return response()->json(['data' => $roles]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->assertNotAboveActor($request, $data['permissions']);

        $role = Role::query()->create([
            'key' => null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
            'permissions' => $data['permissions'],
            'field_access' => $data['field_access'],
        ]);

        return response()->json($this->present($role), 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        if ($role->key === DefaultRoles::OWNER) {
            abort(403, __('The owner role cannot be changed.'));
        }

        $data = $this->validated($request);
        $this->assertNotAboveActor($request, $data['permissions']);
        $this->assertNotAboveActor($request, $role->permissions);

        $role->fill([
            'name' => $role->is_system ? $role->name : $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => $data['permissions'],
            'field_access' => $data['field_access'],
        ])->save();
        $this->access->flush();

        return response()->json($this->present($role));
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        if ($role->is_system) {
            abort(403, __('Prebuilt roles cannot be deleted.'));
        }

        $this->assertNotAboveActor($request, $role->permissions);

        if (MembershipRole::query()->where('role_id', $role->id)->exists()) {
            abort(409, __('This role is still given to people. Remove it from them first.'));
        }

        $role->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{name: string, description?: string|null, permissions: list<string>, field_access: array<string, string>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys($this->catalog->permissions()))],
            'field_access' => ['present', 'array'],
            'field_access.*' => [Rule::enum(FieldAccess::class)],
        ]);

        $fieldAccess = [];

        foreach ($data['field_access'] as $field => $level) {
            if (! is_string($field) || ! $this->catalog->hasField($field)) {
                abort(422, __('Unknown field: :field', ['field' => (string) $field]));
            }

            $fieldAccess[$field] = (string) $level;
        }

        $permissions = array_values(array_map(strval(...), $data['permissions']));
        sort($permissions);

        return [
            'name' => (string) $data['name'],
            'description' => isset($data['description']) ? (string) $data['description'] : null,
            'permissions' => $permissions,
            'field_access' => $fieldAccess,
        ];
    }

    /**
     * Nobody can create or edit a role with rights they do not have themselves.
     *
     * @param  list<string>  $permissions
     */
    private function assertNotAboveActor(Request $request, array $permissions): void
    {
        $actor = $this->currentUser($request);

        if (! $this->access->isOwner($actor) && array_diff($permissions, $this->access->permissions($actor)) !== []) {
            throw new AuthorizationException(__('You cannot give a role with more rights than you have.'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Role $role): array
    {
        return [
            'id' => $role->ulid,
            'key' => $role->key,
            'name' => $role->is_system ? __($role->name) : $role->name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions,
            'field_access' => $role->field_access,
        ];
    }
}
