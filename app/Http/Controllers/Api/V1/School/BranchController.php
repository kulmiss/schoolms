<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BranchController extends Controller
{
    public function __construct(private readonly CurrentSchool $context) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Branch::query()->orderByDesc('is_main')->orderBy('name')->get()->map($this->present(...))]);
    }

    public function store(Request $request, PlanLimits $limits): JsonResponse
    {
        $school = $this->context->get() ?? abort(403);

        if (! $limits->canAddBranch($school)) {
            abort(402, __('Your plan allows :max branches. Ask for an upgrade to add more.', ['max' => (string) $limits->maxBranches($school)]));
        }

        $data = $this->validated($request);
        $branch = Branch::query()->create($data + ['is_main' => false]);

        return response()->json($this->present($branch), 201);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        $branch->fill($this->validated($request, $branch))->save();

        return response()->json($this->present($branch));
    }

    public function destroy(Branch $branch): JsonResponse
    {
        if ($branch->is_main) {
            abort(409, __('The main branch cannot be archived.'));
        }

        $branch->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{name: string, code: string}
     */
    private function validated(Request $request, ?Branch $branch = null): array
    {
        $request->merge(['code' => Str::upper(trim($request->string('code')->toString()))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:16', 'regex:/^[A-Z0-9-]+$/',
                Rule::unique('branches', 'code')->where('school_id', $this->context->idOrFail())->ignore($branch?->id),
            ],
        ]);

        return ['name' => (string) $data['name'], 'code' => (string) $data['code']];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Branch $branch): array
    {
        return ['id' => $branch->ulid, 'name' => $branch->name, 'code' => $branch->code, 'is_main' => $branch->is_main];
    }
}
