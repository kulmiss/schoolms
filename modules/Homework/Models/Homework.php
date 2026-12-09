<?php

declare(strict_types=1);

namespace Modules\Homework\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Recyclable;
use App\RecycleBin\RecyclableModel;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Homework\Database\Factories\HomeworkFactory;

/**
 * Homework for one section (D138–D140). View only for students and parents.
 *
 * @property int $id
 * @property string $ulid
 * @property int $section_id
 * @property int|null $subject_id
 * @property string $title
 * @property string|null $details
 * @property Carbon $set_on
 * @property Carbon $due_on
 * @property int|null $stored_file_id
 * @property int|null $posted_by
 * @property Carbon|null $reminded_at
 * @property-read Section|null $section
 * @property-read Subject|null $subject
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(HomeworkFactory::class)]
class Homework extends Model implements RecyclableModel
{
    /** @use HasFactory<HomeworkFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    protected $table = 'homework';

    protected $fillable = ['school_id', 'section_id', 'subject_id', 'title', 'details', 'set_on', 'due_on', 'stored_file_id', 'posted_by', 'reminded_at'];

    protected function casts(): array
    {
        return ['set_on' => DateOnly::class, 'due_on' => DateOnly::class, 'reminded_at' => 'datetime'];
    }

    public function activityLabel(): ?string
    {
        return $this->title;
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
