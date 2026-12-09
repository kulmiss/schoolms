<?php

declare(strict_types=1);

namespace App\Schools;

use App\Files\PrivateFiles;
use App\Models\School;
use App\Models\StoredFile;

/**
 * A school's look on paper: its logo and main colour, for report cards, ID cards,
 * certificates and receipts. The logo is a private file, put inside the PDF (no link).
 */
final class SchoolBrand
{
    public const DEFAULT_COLOR = '#4F46E5';

    public function __construct(private readonly PrivateFiles $files) {}

    public function color(School $school): string
    {
        return $school->brand_color !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', $school->brand_color) === 1
            ? strtoupper($school->brand_color) : self::DEFAULT_COLOR;
    }

    public function logoFile(School $school): ?StoredFile
    {
        return $school->logo_file_id === null ? null
            : StoredFile::query()->withoutGlobalScopes()->where('school_id', $school->id)->find($school->logo_file_id);
    }

    /** The logo as a data URI for PDFs, or null when the school has none. */
    public function logoDataUri(School $school): ?string
    {
        $file = $this->logoFile($school);
        $bytes = $file === null ? null : $this->files->contents($file);

        return $file === null || $bytes === null ? null : 'data:'.$file->mime.';base64,'.base64_encode($bytes);
    }
}
