<?php

declare(strict_types=1);

namespace Modules\Staff\Models;

use App\Casts\DateOnly;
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
use Modules\Staff\Database\Factories\StaffDocumentFactory;

/**
 * A contract or other document of a staff member (a private file).
 *
 * @property int $id
 * @property string $ulid
 * @property int $staff_profile_id
 * @property int $stored_file_id
 * @property string $type
 * @property string $title
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property Carbon|null $created_at
 * @property-read StaffProfile|null $profile
 * @property-read StoredFile|null $file
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffDocumentFactory::class)]
class StaffDocument extends Model implements RecyclableModel
{
    /** @use HasFactory<StaffDocumentFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const TYPES = ['contract', 'certificate', 'cv', 'id_document', 'other'];

    protected $fillable = ['school_id', 'staff_profile_id', 'stored_file_id', 'type', 'title', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class];
    }

    protected static function booted(): void
    {
        // Gone for good: remove the private file too.
        static::forceDeleted(static function (StaffDocument $document): void {
            $file = StoredFile::query()->find($document->stored_file_id);

            if ($file !== null) {
                app(PrivateFiles::class)->delete($file);
            }
        });
    }

    public function activityType(): string
    {
        return 'staff_document';
    }

    public function activityLabel(): ?string
    {
        $profile = StaffProfile::query()->find($this->staff_profile_id);

        return $this->title.($profile === null ? '' : ' · '.$profile->activityLabel());
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['stored_file_id', 'staff_profile_id'];
    }

    /**
     * @return BelongsTo<StaffProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_profile_id');
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
