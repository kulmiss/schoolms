<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Billing\TellPlatform;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\FeedbackReport;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** The feedback / bug button (brief): to Super Admin + Telegram, with an optional screenshot. */
final class FeedbackController extends Controller
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PrivateFiles $files,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(FeedbackReport::KINDS)],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'page' => ['nullable', 'string', 'max:300'],
            'screenshot' => ['nullable', 'file', 'max:'.(int) config('schoolms.files.max_upload_kb'), 'mimetypes:image/jpeg,image/png,image/webp'],
        ]);
        $user = $this->currentUser($request);
        $school = $this->context->get() ?? abort(403);
        $upload = $request->file('screenshot');
        $file = $upload instanceof UploadedFile ? $this->files->storeDocument($upload, 'feedback.screenshot', $user, 'screenshot') : null;

        try {
            $row = DB::transaction(fn (): FeedbackReport => FeedbackReport::query()->create([
                'user_id' => $user->id,
                'kind' => $data['kind'],
                'message' => trim($data['message']),
                // Only the path: a link's query part could hold private details.
                'page' => isset($data['page']) ? Str::limit((string) parse_url((string) $data['page'], PHP_URL_PATH), 300, '') : null,
                'user_agent' => Str::limit((string) $request->userAgent(), 300, ''),
                'screenshot_file_id' => $file?->id,
                'status' => 'new',
            ]));
        } catch (Throwable $e) {
            if ($file !== null) {
                DB::transaction(fn () => $this->files->delete($file));
            }

            throw $e;
        }

        TellPlatform::send(
            (string) __('Feedback (:kind) from :school', ['kind' => $data['kind'], 'school' => $school->name]),
            (string) __(":message\n\nFrom: :name, :school (:code)\nPage: :page", [
                'message' => $row->message,
                'name' => $user->name,
                'school' => $school->name,
                'code' => $school->code,
                'page' => $row->page ?? '—',
            ]),
        );

        return response()->json(['id' => $row->ulid], 201);
    }
}
