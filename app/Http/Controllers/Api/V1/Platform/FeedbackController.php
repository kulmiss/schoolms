<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Files\PrivateFiles;
use App\Models\FeedbackReport;
use App\Models\School;
use App\Models\StoredFile;
use App\Platform\PlatformAudit;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Feedback and bug reports from schools (brief), for the owner and support helpers. */
final class FeedbackController extends PlatformController
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PlatformAudit $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(FeedbackReport::STATUSES)],
            'kind' => ['nullable', Rule::in(FeedbackReport::KINDS)],
        ]);

        $rows = $this->context->bypass(fn () => FeedbackReport::query()->with(['school:id,ulid,name,code', 'user:id,name,email'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']))
            ->orderByDesc('id')->limit(200)->get());

        return response()->json(['data' => $rows->map(fn (FeedbackReport $r): array => [
            'id' => $r->ulid,
            'school' => $r->school === null ? null : ['id' => $r->school->ulid, 'name' => $r->school->name, 'code' => $r->school->code],
            'by' => $r->user === null ? null : ['name' => $r->user->name, 'email' => $r->user->email],
            'kind' => $r->kind,
            'message' => $r->message,
            'page' => $r->page,
            'user_agent' => $r->user_agent,
            'screenshot' => $r->screenshot_file_id !== null,
            'status' => $r->status,
            'created_at' => $r->created_at?->toIso8601ZuluString(),
        ])->values()]);
    }

    public function update(Request $request, string $feedback): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(FeedbackReport::STATUSES)]]);
        [$row, $school] = $this->find($feedback);

        if ($row->status !== $data['status']) {
            DB::transaction(function () use ($row, $school, $data): void {
                $old = $row->status;
                $this->context->runAs($school, fn (): bool => $row->forceFill(['status' => $data['status']])->save());
                $this->audit->record('feedback.status', $school, ['type' => 'feedback', 'id' => $row->ulid, 'label' => $row->kind], [
                    'status' => ['old' => $old, 'new' => $data['status']],
                ]);
            });
        }

        return response()->json(['ok' => true]);
    }

    /** The screenshot, shown only here (no public URL). */
    public function screenshot(string $feedback, PrivateFiles $files): StreamedResponse
    {
        [$row, $school] = $this->find($feedback);

        return $this->context->runAs($school, function () use ($row, $files): StreamedResponse {
            $file = $row->screenshot_file_id === null ? null : StoredFile::query()->find($row->screenshot_file_id);

            return $files->inline($file ?? abort(404));
        });
    }

    /**
     * @return array{0: FeedbackReport, 1: School}
     */
    private function find(string $ulid): array
    {
        $row = $this->context->bypass(fn (): FeedbackReport => FeedbackReport::query()->where('ulid', $ulid)->firstOrFail());

        return [$row, School::query()->findOrFail($row->school_id)];
    }
}
