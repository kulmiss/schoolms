<?php

declare(strict_types=1);

namespace Modules\Staff\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Membership;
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
use Modules\Staff\Database\Factories\StaffProfileFactory;

/**
 * The staff record of a membership.
 *
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property string $staff_no
 * @property string|null $job_title
 * @property string|null $department
 * @property string|null $employment_type
 * @property Carbon|null $started_on
 * @property Carbon|null $ended_on
 * @property string|null $gender
 * @property Carbon|null $date_of_birth
 * @property string|null $national_id
 * @property string|null $address
 * @property string|null $emergency_name
 * @property string|null $emergency_phone
 * @property string|null $emergency_relation
 * @property list<array{title: string, institution: string|null, year: int|null}>|null $qualifications
 * @property-read Membership|null $membership
 * @property-read StaffBankDetail|null $bank
 * @property-read Collection<int, StaffDocument> $documents
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(StaffProfileFactory::class)]
class StaffProfile extends Model
{
    /** @use HasFactory<StaffProfileFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity;

    public const EMPLOYMENT_TYPES = ['full_time', 'part_time', 'contract', 'volunteer'];

    /** Fields behind the "staff.personal" field permission. */
    public const PERSONAL_FIELDS = ['date_of_birth', 'national_id', 'address', 'emergency_name', 'emergency_phone', 'emergency_relation'];

    protected $fillable = [
        'school_id', 'membership_id', 'staff_no', 'job_title', 'department', 'employment_type', 'started_on', 'ended_on',
        'gender', 'date_of_birth', 'national_id', 'address', 'emergency_name', 'emergency_phone', 'emergency_relation', 'qualifications',
    ];

    protected function casts(): array
    {
        return [
            'started_on' => DateOnly::class,
            'ended_on' => DateOnly::class,
            'date_of_birth' => DateOnly::class,
            'qualifications' => 'array',
        ];
    }

    public function activityType(): string
    {
        return 'staff';
    }

    public function activityLabel(): ?string
    {
        $name = Membership::query()->with('user')->find($this->membership_id)?->user?->name;

        return trim(($name ?? '').' ('.$this->staff_no.')');
    }

    /**
     * @return list<string>
     */
    protected function activityIgnored(): array
    {
        return ['membership_id'];
    }

    /** Personal details are logged as "changed" only. */
    protected function activityMasksExtra(string $key): bool
    {
        return in_array($key, self::PERSONAL_FIELDS, true);
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /**
     * @return HasOne<StaffBankDetail, $this>
     */
    public function bank(): HasOne
    {
        return $this->hasOne(StaffBankDetail::class);
    }

    /**
     * @return HasMany<StaffDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(StaffDocument::class)->orderByDesc('created_at')->orderByDesc('id');
    }
}
