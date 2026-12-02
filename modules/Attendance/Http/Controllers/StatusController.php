<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Features\Features;
use App\Http\Controllers\Controller;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Attendance\Statuses;

/**
 * The school's marks (built-in + its own) and the attendance mode.
 */
final class StatusController extends Controller
{
    public function __construct(
        private readonly Statuses $statuses,
        private readonly SchoolSettings $settings,
        private readonly Features $features,
        private readonly CurrentSchool $context,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'mode' => $this->settings->get('attendance.mode'),
            'settings' => $this->currentSettings(),
            'data' => $this->statuses->all()->map(fn (AttendanceStatus $s): array => self::present($s))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->statuses->all();
        $data = $this->validated($request, null);
        $status = AttendanceStatus::query()->create($data + ['sort' => (int) AttendanceStatus::query()->max('sort') + 10]);

        return response()->json(self::present($status), 201);
    }

    public function update(Request $request, AttendanceStatus $status): JsonResponse
    {
        $data = $this->validated($request, $status);

        if ($status->key === 'present' && ($data['is_active'] ?? true) === false) {
            throw ValidationException::withMessages(['is_active' => __('"Present" is always needed.')]);
        }

        $status->update($data);

        return response()->json(self::present($status));
    }

    public function destroy(AttendanceStatus $status): JsonResponse
    {
        if ($status->isBuiltIn()) {
            throw ValidationException::withMessages(['status' => __('Built-in marks cannot be deleted. You can turn them off.')]);
        }

        if (AttendanceRecord::query()->where('status_id', $status->id)->exists()) {
            throw ValidationException::withMessages(['status' => __('This mark is used in attendance. Turn it off instead.')]);
        }

        $status->delete();

        return response()->json(['ok' => true]);
    }

    /** Attendance mode, the time after which a gate scan is "late", and staff self check-in. */
    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['sometimes', 'string', 'in:daily,period'],
            'late_after' => ['sometimes', 'nullable', 'date_format:H:i'],
            'staff_self' => ['sometimes', 'boolean'],
        ]);
        $school = $this->context->get();

        if (($data['mode'] ?? null) === 'period' && ($school === null || ! $this->features->enabled('timetable', $school))) {
            throw ValidationException::withMessages(['mode' => __('Attendance per lesson needs the timetable. Turn the timetable on first.')]);
        }

        $values = [];

        foreach ($data as $key => $value) {
            $values["attendance.$key"] = $value;
        }

        $this->settings->update($values);

        return response()->json($this->currentSettings());
    }

    /**
     * @return array{mode: mixed, late_after: mixed, staff_self: bool}
     */
    private function currentSettings(): array
    {
        return [
            'mode' => $this->settings->get('attendance.mode'),
            'late_after' => $this->settings->get('attendance.late_after'),
            'staff_self' => $this->settings->bool('attendance.staff_self'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(AttendanceStatus $s): array
    {
        return [
            'id' => $s->ulid,
            'key' => $s->key,
            'name' => $s->name,
            'code' => $s->code,
            'color' => $s->color,
            'counts_as' => $s->counts_as,
            'is_active' => $s->is_active,
        ];
    }

    /**
     * Built-in marks keep what they count as; the school's own marks choose it.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AttendanceStatus $status): array
    {
        $sometimes = $status === null ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$sometimes, 'string', 'max:40', Rule::unique('attendance_statuses', 'name')->where('school_id', $this->context->id())->ignore($status?->id)],
            'code' => [$sometimes, 'string', 'max:3', 'regex:/^[\pL\pN]+$/u'],
            'color' => [$sometimes, 'string', Rule::in(AttendanceStatus::COLORS)],
            'counts_as' => [$status?->isBuiltIn() === true ? 'prohibited' : $sometimes, 'string', Rule::in(AttendanceStatus::KINDS)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim((string) $data['name']);
        }

        if (isset($data['code'])) {
            $data['code'] = mb_strtoupper(trim((string) $data['code']));
        }

        return $data;
    }
}
