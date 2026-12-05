<?php

declare(strict_types=1);

namespace App\Files;

use App\Models\School;
use App\Models\StoredFile;
use App\Models\User;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Private files of the current school (D61).
 *
 * - Kept on a private disk under schools/<school id>/…; there is never a public URL.
 * - Read only through a controller that checked permissions, with download() or inline().
 * - The file type is read from the content, not from the name.
 * - Pictures are turned upright, made smaller and saved as WebP.
 * - All files together must fit in the plan's storage.
 */
final class PrivateFiles
{
    /** Documents: PDF and pictures. */
    public const DOCUMENT_MIMES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /** Photos: pictures only. */
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Pictures inside documents are kept readable but not huge. */
    private const DOCUMENT_IMAGE_SIDE = 2400;

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PlanLimits $limits,
        private readonly ImageProcessor $images,
    ) {}

    /** Stores a document (PDF as it is; pictures made smaller as WebP). */
    public function storeDocument(UploadedFile $file, string $purpose, ?User $by, string $field = 'file'): StoredFile
    {
        $mime = $this->mimeOf($file, self::DOCUMENT_MIMES, $field);
        $name = $this->cleanName($file->getClientOriginalName());

        if ($mime === 'application/pdf') {
            $bytes = (string) file_get_contents($file->getRealPath());

            return $this->store($bytes, 'application/pdf', 'pdf', $purpose, $name, $by);
        }

        $bytes = $this->images->fit($file->getRealPath(), self::DOCUMENT_IMAGE_SIDE, $field);

        return $this->store($bytes, 'image/webp', 'webp', $purpose, $this->withExtension($name, 'webp'), $by);
    }

    /** Stores a photo: a square cut from the middle, as WebP. */
    public function storePhoto(UploadedFile $file, string $purpose, ?User $by, string $field = 'photo'): StoredFile
    {
        $this->mimeOf($file, self::IMAGE_MIMES, $field);
        $bytes = $this->images->square($file->getRealPath(), (int) config('schoolms.files.photo_size'), $field);

        return $this->store($bytes, 'image/webp', 'webp', $purpose, 'photo.webp', $by);
    }

    /** Bytes used by all files of the current school. */
    public function usedBytes(): int
    {
        return (int) StoredFile::query()->sum('size');
    }

    /** The plan's storage in bytes (null = no limit). */
    public function limitBytes(School $school): ?int
    {
        $mb = $this->limits->plan($school)?->storage_mb;

        return $mb === null ? null : $mb * 1024 * 1024;
    }

    /** Removes the record now and the file once the database change is saved. */
    public function delete(StoredFile $file): void
    {
        $disk = $file->disk;
        $path = $file->path;
        $file->delete();

        DB::afterCommit(static fn (): bool => Storage::disk($disk)->delete($path));
    }

    /** Sends the file to save (never shown inside the page). */
    public function download(StoredFile $file, string $name): StreamedResponse
    {
        return Storage::disk($file->disk)->download($file->path, $this->withExtension($this->cleanName($name), $this->extensionOf($file)), $this->headers($file));
    }

    /** The file's bytes, to put inside a PDF the server makes (never sent as a link). */
    public function contents(StoredFile $file): ?string
    {
        return Storage::disk($file->disk)->get($file->path);
    }

    /** Shows a picture inside the page (only for images). */
    public function inline(StoredFile $file): StreamedResponse
    {
        if (! in_array($file->mime, self::IMAGE_MIMES, true)) {
            throw new InvalidArgumentException('Only pictures are shown inline.');
        }

        return Storage::disk($file->disk)->response($file->path, null, $this->headers($file));
    }

    private function store(string $bytes, string $mime, string $extension, string $purpose, string $name, ?User $by): StoredFile
    {
        if (preg_match('/^[a-z][a-z_]*(\.[a-z_]+)*$/', $purpose) !== 1) {
            throw new InvalidArgumentException("Bad file purpose [$purpose].");
        }

        $school = $this->context->get() ?? abort(403);
        $disk = (string) config('schoolms.files.disk');
        $path = 'schools/'.$school->ulid.'/'.str_replace('.', '/', $purpose).'/'.Str::lower((string) Str::ulid()).'.'.$extension;

        return DB::transaction(function () use ($school, $bytes, $mime, $purpose, $name, $by, $disk, $path): StoredFile {
            // Lock the school so two uploads at once cannot pass the storage limit together.
            School::query()->whereKey($school->id)->lockForUpdate()->first();
            $limit = $this->limitBytes($school);

            if ($limit !== null && $this->usedBytes() + strlen($bytes) > $limit) {
                abort(402, __('Your plan storage (:mb MB) is full. Delete old files or ask for an upgrade.', ['mb' => (string) intdiv($limit, 1024 * 1024)]));
            }

            if (! Storage::disk($disk)->put($path, $bytes)) {
                throw new RuntimeException('The file could not be saved.');
            }

            try {
                return StoredFile::query()->create([
                    'disk' => $disk,
                    'path' => $path,
                    'purpose' => $purpose,
                    'original_name' => $name,
                    'mime' => $mime,
                    'size' => strlen($bytes),
                    'created_by' => $by?->id,
                ]);
            } catch (Throwable $e) {
                Storage::disk($disk)->delete($path);

                throw $e;
            }
        });
    }

    /**
     * @param  list<string>  $allowed
     */
    private function mimeOf(UploadedFile $file, array $allowed, string $field): string
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([$field => __('The upload failed. Please try again.')]);
        }

        if ($file->getSize() > (int) config('schoolms.files.max_upload_kb') * 1024) {
            throw ValidationException::withMessages([$field => __('The file is too big. The most is :mb MB.', ['mb' => (string) intdiv((int) config('schoolms.files.max_upload_kb'), 1024)])]);
        }

        // Read from the content: a renamed file cannot pretend to be another type.
        $mime = (string) $file->getMimeType();

        if (! in_array($mime, $allowed, true)) {
            throw ValidationException::withMessages([$field => $allowed === self::IMAGE_MIMES
                ? __('Use a JPG, PNG or WebP picture.')
                : __('Use a PDF or a JPG, PNG or WebP picture.')]);
        }

        return $mime;
    }

    /** A safe file name: no folders, no control signs, not too long. */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name);
        $name = trim(Str::limit($name, 150, ''));

        return $name === '' ? 'file' : $name;
    }

    private function withExtension(string $name, string $extension): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);

        return ($base === '' ? 'file' : $base).'.'.$extension;
    }

    private function extensionOf(StoredFile $file): string
    {
        return match ($file->mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'webp',
        };
    }

    /**
     * @return array<string, string>
     */
    private function headers(StoredFile $file): array
    {
        return [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
        ];
    }
}
