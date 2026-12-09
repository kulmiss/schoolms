<?php

declare(strict_types=1);

namespace Modules\Students\Http\Controllers;

use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;
use Modules\Students\Models\StudentMedical;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The student's photo, medical notes and documents (D61, D62).
 * Every file is private: it is read only here, after the permission checks.
 */
final class StudentFileController extends Controller
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function __construct(
        private readonly PrivateFiles $files,
        private readonly FieldGuard $fields,
        private readonly ActivityLog $activity,
    ) {}

    public function showPhoto(Student $student): StreamedResponse
    {
        $photo = $student->photo_file_id === null ? null : StoredFile::query()->find($student->photo_file_id);

        return $this->files->inline($photo ?? abort(404));
    }

    public function storePhoto(Request $request, Student $student): JsonResponse
    {
        $request->validate(['photo' => ['required', 'file']]);
        $upload = $request->file('photo');
        $upload instanceof UploadedFile || abort(422);

        $new = $this->files->storePhoto($upload, 'students.photos', $this->currentUser($request));

        try {
            DB::transaction(function () use ($student, $new): void {
                $old = $student->photo_file_id === null ? null : StoredFile::query()->find($student->photo_file_id);
                $student->update(['photo_file_id' => $new->id]);

                if ($old !== null) {
                    $this->files->delete($old);
                }

                $this->activity->record('student.photo_changed', $this->subject($student));
            });
        } catch (Throwable $e) {
            DB::transaction(fn () => $this->files->delete($new));

            throw $e;
        }

        return response()->json(['photo' => $new->ulid]);
    }

    public function destroyPhoto(Student $student): JsonResponse
    {
        $old = $student->photo_file_id === null ? null : StoredFile::query()->find($student->photo_file_id);

        if ($old !== null) {
            DB::transaction(function () use ($student, $old): void {
                $student->update(['photo_file_id' => null]);
                $this->files->delete($old);
                $this->activity->record('student.photo_removed', $this->subject($student));
            });
        }

        return response()->json(['photo' => null]);
    }

    public function updateMedical(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->mustEdit($user, 'students.medical');

        $data = $request->validate([
            'blood_group' => ['nullable', Rule::in(self::BLOOD_GROUPS)],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'conditions' => ['nullable', 'string', 'max:1000'],
            'medications' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $clean = [];

        foreach (StudentMedical::FIELDS as $key) {
            $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
            $clean[$key] = $value === '' ? null : $value;
        }

        $medical = DB::transaction(function () use ($student, $clean): StudentMedical {
            $medical = StudentMedical::query()->firstOrNew(['student_id' => $student->id]);
            $changed = array_values(array_filter(StudentMedical::FIELDS, fn (string $k): bool => $medical->getAttribute($k) !== $clean[$k]));

            $medical->fill($clean + ['has_alert' => $clean['allergies'] !== null || $clean['conditions'] !== null]);
            $medical->save();

            if ($changed !== []) {
                // Only WHICH notes changed: the log may be read by people who may not see them.
                $this->activity->record('student.medical_changed', $this->subject($student), array_fill_keys($changed, ['masked' => true]));
            }

            return $medical;
        });

        return response()->json(self::presentMedical($medical));
    }

    public function storeDocument(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->mustEdit($user, 'students.documents');

        $data = $request->validate([
            'file' => ['required', 'file'],
            'type' => ['required', Rule::in(StudentDocument::TYPES)],
            'title' => ['required', 'string', 'max:120'],
        ]);
        $upload = $request->file('file');
        $upload instanceof UploadedFile || abort(422);

        $stored = $this->files->storeDocument($upload, 'students.documents', $user);

        try {
            $document = StudentDocument::query()->create([
                'student_id' => $student->id,
                'stored_file_id' => $stored->id,
                'type' => $data['type'],
                'title' => trim((string) $data['title']),
            ]);
        } catch (Throwable $e) {
            DB::transaction(fn () => $this->files->delete($stored));

            throw $e;
        }

        return response()->json(self::presentDocument($document->load('file')), 201);
    }

    public function download(Request $request, StudentDocument $document): StreamedResponse
    {
        $user = $this->currentUser($request);

        if (! $this->fields->level($user, 'students.documents')->canView()) {
            abort(403, __('You may not open student documents.'));
        }

        // A document of a student in the recycle bin is not opened.
        $document->student !== null || abort(404);
        $file = $document->file ?? abort(404);

        return $this->files->download($file, $document->title);
    }

    public function destroyDocument(Request $request, StudentDocument $document): JsonResponse
    {
        $this->mustEdit($this->currentUser($request), 'students.documents');
        $document->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentMedical(?StudentMedical $medical): array
    {
        $out = ['has_alert' => (bool) $medical?->has_alert];

        foreach (StudentMedical::FIELDS as $key) {
            $out[$key] = $medical?->getAttribute($key);
        }

        return $out;
    }

    /**
     * Only what a class teacher needs to keep the child safe.
     *
     * @return array<string, mixed>
     */
    public static function presentMedicalAlert(?StudentMedical $medical): array
    {
        return [
            'has_alert' => (bool) $medical?->has_alert,
            'blood_group' => null,
            'allergies' => $medical?->allergies,
            'conditions' => $medical?->conditions,
            'medications' => null,
            'notes' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentDocument(StudentDocument $document): array
    {
        return [
            'id' => $document->ulid,
            'type' => $document->type,
            'title' => $document->title,
            'mime' => $document->file?->mime,
            'size' => $document->file?->size,
            'added_at' => $document->created_at?->toIso8601String(),
        ];
    }

    private function mustEdit(User $user, string $field): void
    {
        if ($this->fields->level($user, $field) !== FieldAccess::Edit) {
            abort(403, __('You may not change these details.'));
        }
    }

    /**
     * @return array{type: string, id: string, label: string|null}
     */
    private function subject(Student $student): array
    {
        return ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()];
    }
}
