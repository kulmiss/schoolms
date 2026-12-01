<?php

declare(strict_types=1);

namespace Modules\Students\Models;

use App\Casts\DateOnly;
use App\Files\PrivateFiles;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\Models\StoredFile;
use App\Models\User;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Students\Database\Factories\StudentFactory;

/**
 * @property int $id
 * @property string $ulid
 * @property string $student_no
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string|null $gender
 * @property Carbon|null $date_of_birth
 * @property string $status
 * @property Carbon $admitted_on
 * @property Carbon|null $left_on
 * @property string|null $left_reason
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $national_id
 * @property int|null $family_id
 * @property int|null $user_id
 * @property int|null $photo_file_id
 * @property-read Family|null $family
 * @property-read User|null $user
 * @property-read Collection<int, Enrollment> $enrollments
 * @property-read Collection<int, StudentGuardian> $guardianLinks
 * @property-read StudentMedical|null $medical
 * @property-read Collection<int, StudentDocument> $documents
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StudentFactory::class)]
class Student extends Model implements RecyclableModel
{
    /** @use HasFactory<StudentFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const STATUSES = ['active', 'left', 'alumni'];

    public const GENDERS = ['female', 'male'];

    /** Fields behind the "students.contact" field permission. */
    public const CONTACT_FIELDS = ['address', 'phone', 'email'];

    /** Fields behind the "students.identity" field permission. */
    public const IDENTITY_FIELDS = ['national_id'];

    protected $fillable = [
        'school_id', 'student_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth',
        'status', 'admitted_on', 'left_on', 'left_reason', 'address', 'phone', 'email', 'national_id', 'family_id', 'user_id', 'photo_file_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => DateOnly::class,
            'admitted_on' => DateOnly::class,
            'left_on' => DateOnly::class,
        ];
    }

    protected static function booted(): void
    {
        // Purged for good (after 30 days in the bin, or "delete forever"): its private files go too.
        static::forceDeleting(static function (Student $student): void {
            StudentDocument::query()->withTrashed()->where('student_id', $student->id)->get()
                ->each(fn (StudentDocument $document): ?bool => $document->forceDelete());

            $photo = $student->photo_file_id === null ? null : StoredFile::query()->find($student->photo_file_id);

            if ($photo !== null) {
                app(PrivateFiles::class)->delete($photo);
            }
        });
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    public function activityLabel(): ?string
    {
        return $this->fullName().' ('.$this->student_no.')';
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['family_id', 'user_id', 'photo_file_id'];
    }

    /** Protected fields are logged as "changed" only: the log may be read by people who may not see them. */
    protected function activityMasksExtra(string $key): bool
    {
        return in_array($key, ['address', 'national_id'], true);
    }

    /**
     * @return BelongsTo<Family, $this>
     */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    /**
     * @return HasMany<StudentGuardian, $this>
     */
    public function guardianLinks(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    /**
     * @return HasOne<StudentMedical, $this>
     */
    public function medical(): HasOne
    {
        return $this->hasOne(StudentMedical::class);
    }

    /**
     * @return HasMany<StudentDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class)->orderByDesc('created_at')->orderByDesc('id');
    }
}
