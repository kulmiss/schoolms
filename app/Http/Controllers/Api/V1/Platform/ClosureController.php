<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\ClosureRequest;
use App\Models\School;
use App\Platform\PlatformAudit;
use App\Platform\SchoolRetention;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Closure requests from school owners, and data retention of closed schools (brief, D170).
 * The platform owner decides.
 */
final class ClosureController extends PlatformController
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PlatformAudit $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in([ClosureRequest::OPEN, ClosureRequest::APPROVED, ClosureRequest::DECLINED, ClosureRequest::WITHDRAWN])]]);

        $rows = $this->context->bypass(fn () => ClosureRequest::query()->with(['school:id,ulid,name,code,status', 'user:id,name,email'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByDesc('id')->limit(200)->get());

        return response()->json(['data' => $rows->map(fn (ClosureRequest $r): array => [
            'id' => $r->ulid,
            'school' => $r->school === null ? null : ['id' => $r->school->ulid, 'name' => $r->school->name, 'code' => $r->school->code, 'status' => $r->school->status],
            'by' => $r->user === null ? null : ['name' => $r->user->name, 'email' => $r->user->email],
            'reason' => $r->reason,
            'status' => $r->status,
            'created_at' => $r->created_at?->toIso8601ZuluString(),
        ])->values()]);
    }

    /** Approve = close the school now and set when its data is deleted; or decline. */
    public function answer(Request $request, string $closure): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'keep_days' => ['sometimes', 'nullable', 'integer', 'min:'.SchoolRetention::MIN_DAYS, 'max:3650'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $staff = $this->staff($request);
        $row = $this->context->bypass(fn (): ClosureRequest => ClosureRequest::query()->where('ulid', $closure)->firstOrFail());
        $school = School::query()->findOrFail($row->school_id);

        DB::transaction(function () use ($row, $school, $data, $staff): void {
            $locked = $this->context->runAs($school, fn (): ClosureRequest => ClosureRequest::query()->whereKey($row->id)->lockForUpdate()->firstOrFail());

            if ($locked->status !== ClosureRequest::OPEN) {
                abort(409, __('This request was already answered.'));
            }

            $approve = $data['decision'] === 'approve';
            $this->context->runAs($school, fn (): bool => $locked->forceFill([
                'status' => $approve ? ClosureRequest::APPROVED : ClosureRequest::DECLINED,
                'handled_by' => $staff->id,
                'handled_at' => now(),
            ])->save());

            $changes = ['reason' => ['new' => $data['reason']]];

            if ($approve && $school->status !== School::STATUS_CLOSED) {
                $keep = array_key_exists('keep_days', $data) ? $data['keep_days'] : SchoolRetention::DEFAULT_DAYS;
                $deleteOn = $keep === null ? null : SchoolRetention::today($school)->addDays((int) $keep)->toDateString();
                $changes['status'] = ['old' => $school->status, 'new' => School::STATUS_CLOSED];
                $changes['delete_data_on'] = ['new' => $deleteOn];
                $school->forceFill(['status' => School::STATUS_CLOSED, 'delete_data_on' => $deleteOn, 'delete_warning_sent' => false])->save();
            }

            $this->audit->record($approve ? 'closure.approved' : 'closure.declined', $school, ['type' => 'closure_request', 'id' => $row->ulid, 'label' => $school->name], $changes);
        });

        return response()->json(['ok' => true]);
    }

    /** D170: change when a closed school's data is deleted, or keep it (null). */
    public function retention(Request $request, School $school): JsonResponse
    {
        $data = $request->validate([
            'delete_data_on' => ['present', 'nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($school->status !== School::STATUS_CLOSED || $school->data_deleted_at !== null) {
            abort(409, __('Only a closed school that still has its data has a deletion date.'));
        }

        $new = $data['delete_data_on'];
        $earliest = SchoolRetention::today($school)->addDays(SchoolRetention::MIN_DAYS)->toDateString();

        if ($new !== null && $new < $earliest) {
            abort(422, __('Choose a day at least :days days from today, so the owner is told in time.', ['days' => SchoolRetention::MIN_DAYS]));
        }

        $old = $school->delete_data_on?->toDateString();

        if ($old !== $new) {
            DB::transaction(function () use ($school, $old, $new, $data): void {
                $school->forceFill(['delete_data_on' => $new, 'delete_warning_sent' => false])->save();
                $this->audit->record('school.retention_changed', $school, ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name], [
                    'delete_data_on' => ['old' => $old, 'new' => $new],
                    'reason' => ['new' => $data['reason']],
                ]);
            });
        }

        return response()->json(['delete_data_on' => $new]);
    }
}
