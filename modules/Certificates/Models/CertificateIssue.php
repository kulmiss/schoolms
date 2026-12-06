<?php

declare(strict_types=1);

namespace Modules\Certificates\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\SchoolBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Certificates\Database\Factories\CertificateIssueFactory;
use Modules\Students\Models\Student;

/**
 * One certificate or letter given to one student: its number and the text exactly as printed.
 * Never deleted; a mistake is withdrawn (revoked) with a reason, so numbers stay honest.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $template_id
 * @property int $student_id
 * @property string $number
 * @property string $kind certificate|letter
 * @property string $title
 * @property string $body
 * @property list<string> $signers
 * @property string $paper
 * @property Carbon $issued_on
 * @property int|null $issued_by
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_reason
 * @property int|null $revoked_by
 * @property Carbon|null $created_at
 * @property-read Student|null $student
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(CertificateIssueFactory::class)]
class CertificateIssue extends Model
{
    /** @use HasFactory<CertificateIssueFactory> */
    use BelongsToSchool, HasFactory, HasPublicId;

    protected $fillable = ['school_id', 'template_id', 'student_id', 'number', 'kind', 'title', 'body', 'signers', 'paper',
        'issued_on', 'issued_by', 'revoked_at', 'revoked_reason', 'revoked_by'];

    protected function casts(): array
    {
        return ['signers' => 'array', 'issued_on' => 'date', 'revoked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
