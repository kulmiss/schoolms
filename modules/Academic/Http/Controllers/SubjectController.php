<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Subject;
use Modules\Academic\Names;

final class SubjectController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Subject::query()->orderBy('name')->get()->map($this->present(...))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $subject = Subject::query()->create($this->validated($request));

        return response()->json($this->present($subject), 201);
    }

    public function update(Request $request, Subject $subject): JsonResponse
    {
        $subject->update($this->validated($request, $subject));

        return response()->json($this->present($subject->refresh()));
    }

    public function destroy(Subject $subject): JsonResponse
    {
        $subject->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{name: string, code: string}
     */
    private function validated(Request $request, ?Subject $subject = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:16', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);

        $code = mb_strtoupper(trim($data['code']));

        if (Names::subjectCodeTaken($code, $subject?->id)) {
            throw ValidationException::withMessages(['code' => __('Another subject already has this code.')]);
        }

        return ['name' => trim($data['name']), 'code' => $code];
    }

    /**
     * @return array{id: string, name: string, code: string}
     */
    private function present(Subject $subject): array
    {
        return ['id' => $subject->ulid, 'name' => $subject->name, 'code' => $subject->code];
    }
}
