<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Activity\ActivityLog;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Schools\SchoolBrand;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** The school logo: everyone in the school may see it; the owner side changes it. */
final class SchoolLogoController extends Controller
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PrivateFiles $files,
        private readonly SchoolBrand $brand,
        private readonly ActivityLog $activity,
    ) {}

    public function show(): StreamedResponse
    {
        return $this->files->inline($this->brand->logoFile($this->school()) ?? abort(404));
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp']],
            ['logo.mimetypes' => __('The logo must be a picture (JPG, PNG or WebP).')]);
        $upload = $request->file('logo');
        $upload instanceof UploadedFile || abort(422);
        $school = $this->school();
        // Kept in its shape (a logo is rarely square), at most the document size, as WebP.
        $new = $this->files->storeDocument($upload, 'school.logo', $this->currentUser($request), 'logo');

        try {
            DB::transaction(function () use ($school, $new): void {
                $old = $this->brand->logoFile($school);
                $school->forceFill(['logo_file_id' => $new->id])->save();

                if ($old !== null) {
                    $this->files->delete($old);
                }

                $this->activity->record('school.logo_changed', ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name]);
            });
        } catch (Throwable $e) {
            DB::transaction(fn () => $this->files->delete($new));

            throw $e;
        }

        return response()->json(['logo' => $new->ulid]);
    }

    public function destroy(): JsonResponse
    {
        $school = $this->school();
        $old = $this->brand->logoFile($school);

        if ($old !== null) {
            DB::transaction(function () use ($school, $old): void {
                $school->forceFill(['logo_file_id' => null])->save();
                $this->files->delete($old);
                $this->activity->record('school.logo_removed', ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name]);
            });
        }

        return response()->json(['logo' => null]);
    }

    private function school(): School
    {
        return $this->context->get() ?? abort(403, __('Please choose a school first.'));
    }
}
