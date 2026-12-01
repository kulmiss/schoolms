<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Files\PrivateFiles;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\Models\StoredFile;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Students\Database\Factories\StudentDocumentFactory;

/**
 * A private document of a student (birth certificate, previous school report, ...).
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $stored_file_id
 * @property string $type
 * @property string $title
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 * @property-read StoredFile|null $file
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentDocumentFactory::class)]
class StudentDocument extends Model implements RecyclableModel
{
    /** @use HasFactory<StudentDocumentFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const TYPES = ['birth_certificate', 'previous_school', 'medical', 'id_document', 'photo_consent', 'other'];

    protected $fillable = ['school_id', 'student_id', 'stored_file_id', 'type', 'title'];

    protected static function booted(): void
    {
        // Gone for good: remove the private file too.
        static::forceDeleted(static function (StudentDocument $document): void {
            $file = StoredFile::query()->find($document->stored_file_id);

            if ($file !== null) {
                app(PrivateFiles::class)->delete($file);
            }
        });
    }

    public function activityLabel(): ?string
    {
        // The student's record is named so the log reads "Birth certificate · Amina Yusuf (HS-2026-0001)".
        $student = Student::query()->withTrashed()->find($this->student_id);

        return $this->title.($student === null ? '' : ' · '.$student->activityLabel());
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['stored_file_id', 'student_id'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
