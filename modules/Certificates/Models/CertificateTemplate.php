<?php

declare(strict_types=1);

namespace Modules\Certificates\Models;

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
use Modules\Certificates\Database\Factories\CertificateTemplateFactory;

/**
 * A certificate or letter layout with placeholders such as {student_name}.
 *
 * @property int $id
 * @property string $ulid
 * @property string $kind certificate|letter
 * @property string $name
 * @property string $title
 * @property string $body
 * @property list<string> $signers
 * @property string $paper A4|Letter
 * @property string|null $built_in
 */
#[UseEloquentBuilder(SchoolBuilder::class)]
#[UseFactory(CertificateTemplateFactory::class)]
class CertificateTemplate extends Model implements RecyclableModel
{
    /** @use HasFactory<CertificateTemplateFactory> */
    use BelongsToSchool, HasFactory, HasPublicId, RecordsActivity, Recyclable;

    public const KINDS = ['certificate', 'letter'];

    public const PAPERS = ['A4', 'Letter'];

    protected $fillable = ['school_id', 'kind', 'name', 'title', 'body', 'signers', 'paper', 'built_in'];

    protected function casts(): array
    {
        return ['signers' => 'array'];
    }

    public function activityLabel(): ?string
    {
        return $this->name;
    }
}
